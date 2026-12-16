<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\CustomerRelationsPermissionGrant;
use App\Models\Department;
use App\Models\SystemHistoryEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerRelationsPermissionGrantTest extends TestCase
{
    use RefreshDatabase;

    public function test_department_membership_does_not_grant_cr_scopes_and_grant_is_narrow_and_revocable(): void
    {
        $crDepartment = Department::customerRelations();
        $admin = $this->staff(StaffRole::Admin, ['department_id' => $crDepartment->id]);
        $staff = $this->staff(StaffRole::DepartmentStaff, ['department_id' => $crDepartment->id]);

        $this->actingAs($staff)->get(route('cr.review-queue'))->assertForbidden();
        $this->actingAs($admin)->post(route('staff.cr-permissions.store', $staff), ['scope' => 'review_queue', 'reason' => 'Temporary queue assistance for a designated coverage period.'])->assertRedirect();
        $grant = CustomerRelationsPermissionGrant::query()->firstOrFail();
        $this->assertSame($admin->id, $grant->granted_by);
        $this->assertSame('review_queue', $grant->scope);
        $this->assertDatabaseHas('system_history_events', ['event_type' => 'permission.granted', 'actor_user_id' => $admin->id, 'subject_user_id' => $staff->id]);
        $grantEvent = SystemHistoryEvent::where('event_type', 'permission.granted')->firstOrFail();
        $this->assertSame('review_queue', $grantEvent->details['scope']);
        $this->assertArrayNotHasKey('grant_reason', $grantEvent->details);
        $this->actingAs($staff)->get(route('cr.review-queue'))->assertOk();
        $this->get(route('cr.resolution-reports'))->assertForbidden();

        $this->actingAs($admin)->patch(route('staff.cr-permissions.revoke', [$staff, $grant]), ['reason' => 'Coverage period ended and queue access is no longer required.'])->assertRedirect();
        $this->assertDatabaseHas('customer_relations_permission_grants', ['id' => $grant->id, 'status' => 'revoked', 'revoked_by' => $admin->id]);
        $this->assertDatabaseHas('system_history_events', ['event_type' => 'permission.revoked', 'actor_user_id' => $admin->id, 'subject_user_id' => $staff->id]);
        $this->actingAs($staff)->get(route('cr.review-queue'))->assertForbidden();
    }

    public function test_admin_outside_customer_relations_cannot_grant_permissions_and_department_transfer_revokes_scope(): void
    {
        $crDepartment = Department::customerRelations();
        $otherDepartment = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $unrelatedAdmin = $this->staff(StaffRole::Admin, ['department_id' => $otherDepartment->id]);
        $crAdmin = $this->staff(StaffRole::Admin, ['department_id' => $crDepartment->id]);
        $staff = $this->staff(StaffRole::DepartmentStaff, ['department_id' => $crDepartment->id]);

        $this->actingAs($unrelatedAdmin)->post(route('staff.cr-permissions.store', $staff), ['scope' => 'review_queue', 'reason' => 'Unauthorized attempt to grant a scoped permission.'])->assertForbidden();
        $this->actingAs($crAdmin)->post(route('staff.cr-permissions.store', $staff), ['scope' => 'review_queue', 'reason' => 'Temporary review queue coverage for this employee.'])->assertRedirect();

        $this->put(route('staff.update', $staff), [
            'employee_id' => $staff->employee_id, 'name' => $staff->name, 'username' => $staff->username, 'email' => $staff->email,
            'role' => StaffRole::DepartmentStaff->value, 'department_id' => $otherDepartment->id, 'reason' => 'Transfer to Loans department after team assignment change.',
        ])->assertRedirect();

        $this->assertDatabaseHas('customer_relations_permission_grants', ['user_id' => $staff->id, 'status' => 'revoked', 'revoked_by' => $crAdmin->id]);
        $this->actingAs($staff)->get(route('cr.review-queue'))->assertForbidden();
    }

    public function test_super_admin_can_manage_scoped_permissions_without_granting_the_cr_role(): void
    {
        $superAdmin = $this->staff(StaffRole::SuperAdmin);
        $staff = $this->staff(StaffRole::DepartmentStaff, ['department_id' => Department::customerRelations()->id]);
        $this->actingAs($superAdmin)->post(route('staff.cr-permissions.store', $staff), ['scope' => 'review_history', 'reason' => 'Authorized review history coverage for the assigned staff member.'])->assertRedirect();

        $this->assertSame(StaffRole::DepartmentStaff, $staff->fresh()->role);
        $this->assertDatabaseHas('customer_relations_permission_grants', ['user_id' => $staff->id, 'granted_by' => $superAdmin->id, 'scope' => 'review_history', 'status' => 'active']);
        $this->actingAs($staff)->get(route('cr.review-history'))->assertOk();
        $this->get(route('cr.review-queue'))->assertForbidden();
    }

    public function test_admin_and_super_admin_navigation_exposes_the_authorized_cr_workspace(): void
    {
        $superAdmin = $this->staff(StaffRole::SuperAdmin);
        $admin = $this->staff(StaffRole::Admin, ['department_id' => Department::customerRelations()->id]);
        $workspaceUrl = route('cr.dashboard');

        $this->actingAs($superAdmin)->get(route('dashboard'))
            ->assertOk()->assertSee('Customer Relations')->assertSee($workspaceUrl, false);
        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()->assertSee('Customer Relations')->assertSee($workspaceUrl, false);

        $staff = $this->staff(StaffRole::DepartmentStaff, ['department_id' => Department::customerRelations()->id]);
        $this->actingAs($staff)->get(route('dashboard'))->assertOk()->assertDontSee($workspaceUrl, false);
        $this->get(route('cr.review-queue'))->assertForbidden();

        CustomerRelationsPermissionGrant::create([
            'user_id' => $staff->id, 'department_id' => $staff->department_id, 'scope' => 'review_queue',
            'granted_by' => $admin->id, 'grant_reason' => 'Navigation diagnostic scoped grant for review queue.',
            'granted_at' => now('UTC'), 'status' => 'active',
        ]);
        $this->get(route('dashboard'))->assertOk()->assertSee(route('cr.review-queue'), false)
            ->assertDontSee(route('cr.review-history'), false);
    }

    private function staff(StaffRole $role, array $attributes = []): User
    {
        static $counter = 0;
        $counter++;
        $departmentId = $role === StaffRole::SuperAdmin ? null : Department::customerRelations()->id;

        return User::create(array_merge([
            'employee_id' => 'CR-PERM-EMP-'.$counter, 'name' => 'Permission Staff '.$counter,
            'username' => 'cr-perm-user-'.$counter, 'email' => 'cr-perm-email-'.$counter.'@example.test',
            'password' => 'safe-password', 'role' => $role, 'department_id' => $departmentId, 'is_active' => true,
        ], $attributes));
    }
}
