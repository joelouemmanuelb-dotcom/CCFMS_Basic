<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\Department;
use App\Models\StaffGovernanceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffManagementSeparationTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_view_all_super_admin_accounts_read_only_and_open_own_profile(): void
    {
        $signedInSuperAdmin = $this->staff(StaffRole::SuperAdmin, ['name' => 'Current Super Admin']);
        $otherSuperAdmin = $this->staff(StaffRole::SuperAdmin, ['name' => 'Other Super Admin']);
        $ordinaryStaff = $this->staff(StaffRole::Cr, ['name' => 'Visible CR Staff']);

        $this->actingAs($signedInSuperAdmin)->get(route('staff.index'))
            ->assertOk()
            ->assertSee('Visible CR Staff')
            ->assertSee('Current Super Admin')
            ->assertSee('Other Super Admin')
            ->assertSee($otherSuperAdmin->employee_id)
            ->assertSee($otherSuperAdmin->email)
            ->assertSee('3 accounts shown')
            ->assertSee(route('profile.show'), false)
            ->assertDontSee(route('staff.edit', $signedInSuperAdmin), false)
            ->assertDontSee(route('staff.edit', $otherSuperAdmin), false)
            ->assertSee('Open Profile')
            ->assertSee('View only');

        $this->get(route('staff.index', ['search' => 'Other Super Admin']))
            ->assertOk()->assertSee('value="Other Super Admin"', false)
            ->assertSee('Other Super Admin')->assertSee($otherSuperAdmin->employee_id);
        $this->get(route('staff.index', ['role' => StaffRole::SuperAdmin->value]))
            ->assertOk()->assertSee('2 accounts shown')
            ->assertSee('Current Super Admin')->assertSee('Other Super Admin');

        $this->get(route('staff.edit', $otherSuperAdmin))->assertNotFound();
        $this->put(route('staff.update', $otherSuperAdmin), $this->updatePayload($otherSuperAdmin))->assertNotFound();
        $this->patch(route('staff.activation', $otherSuperAdmin), ['reason' => 'Change access for account review.'])->assertNotFound();
        $this->get(route('profile.show'))->assertOk()->assertSee('Current Super Admin');

        $this->assertDatabaseHas('users', ['id' => $ordinaryStaff->id]);
        $this->assertDatabaseHas('users', ['id' => $otherSuperAdmin->id]);
    }

    public function test_admin_can_view_super_admin_accounts_but_cannot_manage_them(): void
    {
        $admin = $this->staff(StaffRole::Admin);
        $activeSuperAdmin = $this->staff(StaffRole::SuperAdmin, ['name' => 'Visible Active Super Admin']);
        $inactiveSuperAdmin = $this->staff(StaffRole::SuperAdmin, ['name' => 'Visible Inactive Super Admin', 'is_active' => false]);

        $this->actingAs($admin)->get(route('staff.index'))
            ->assertOk()->assertSee('Visible Active Super Admin')->assertSee('Visible Inactive Super Admin')
            ->assertSee($activeSuperAdmin->employee_id)->assertSee($inactiveSuperAdmin->email)
            ->assertDontSee(route('staff.edit', $activeSuperAdmin), false)
            ->assertDontSee(route('staff.edit', $inactiveSuperAdmin), false)
            ->assertSee('View only');

        $this->get(route('staff.edit', $activeSuperAdmin))->assertNotFound();
        $this->put(route('staff.update', $activeSuperAdmin), $this->updatePayload($activeSuperAdmin))->assertNotFound();
        $this->patch(route('staff.activation', $activeSuperAdmin), ['reason' => 'Attempted unauthorized deactivation.'])->assertNotFound();
        $this->patch(route('staff.activation', $inactiveSuperAdmin), ['reason' => 'Attempted unauthorized reactivation.'])->assertNotFound();

        $this->assertDatabaseHas('users', ['id' => $activeSuperAdmin->id, 'is_active' => true]);
        $this->assertDatabaseHas('users', ['id' => $inactiveSuperAdmin->id, 'is_active' => false]);
    }

    public function test_customer_relations_and_department_staff_cannot_view_super_admin_directory_entries(): void
    {
        $superAdmin = $this->staff(StaffRole::SuperAdmin, ['name' => 'Hidden From Staff Roles']);
        $cr = $this->staff(StaffRole::Cr);
        $department = Department::create(['name' => 'Visibility Test Department', 'code' => 'VIS']);
        $departmentStaff = $this->staff(StaffRole::DepartmentStaff, ['department_id' => $department->id]);

        foreach ([$cr, $departmentStaff] as $viewer) {
            $this->actingAs($viewer)->get(route('staff.index'))
                ->assertForbidden()->assertDontSee('Hidden From Staff Roles')->assertDontSee($superAdmin->email);
        }
    }

    public function test_super_admin_cannot_mutate_another_super_admin_through_staff_endpoints(): void
    {
        $actor = $this->staff(StaffRole::SuperAdmin, ['name' => 'Acting Super Admin']);
        $target = $this->staff(StaffRole::SuperAdmin, ['name' => 'Protected Super Admin']);

        $this->actingAs($actor)->get(route('staff.edit', $target))->assertNotFound();
        $this->put(route('staff.update', $target), $this->updatePayload($target))->assertNotFound();
        $this->patch(route('staff.activation', $target), ['reason' => 'Attempted unauthorized status change.'])->assertNotFound();

        $this->assertDatabaseHas('users', ['id' => $target->id, 'name' => 'Protected Super Admin', 'is_active' => true]);
    }

    public function test_admin_can_view_but_cannot_edit_or_mutate_another_admin_account(): void
    {
        $admin = $this->staff(StaffRole::Admin, ['name' => 'Acting Admin']);
        $target = $this->staff(StaffRole::Admin, ['name' => 'Read Only Admin']);
        $otherDepartment = Department::create(['name' => 'Loans', 'code' => 'LOANS']);

        $this->actingAs($admin)->get(route('staff.index'))
            ->assertOk()->assertSee('Read Only Admin')->assertSee('Request changes')
            ->assertSee(route('staff.admin-change-requests.create', $target), false)
            ->assertDontSee(route('staff.edit', $target), false);
        $this->get(route('staff.edit', $target))->assertNotFound();

        $identityChange = $this->updatePayload($target);
        $identityChange['name'] = 'Unauthorized Name Change';
        $identityChange['username'] = 'unauthorized-name-change';
        $identityChange['email'] = 'unauthorized-name-change@example.test';
        $this->put(route('staff.update', $target), $identityChange)->assertNotFound();

        $departmentChange = $this->updatePayload($target);
        $departmentChange['department_id'] = $otherDepartment->id;
        $departmentChange['reason'] = 'Attempted unauthorized Admin reassignment.';
        $this->put(route('staff.update', $target), $departmentChange)->assertNotFound();

        $roleChange = $this->updatePayload($target);
        $roleChange['role'] = StaffRole::DepartmentStaff->value;
        $roleChange['department_id'] = $otherDepartment->id;
        $roleChange['reason'] = 'Attempted unauthorized Admin role change.';
        $this->put(route('staff.update', $target), $roleChange)->assertNotFound();
        $this->patch(route('staff.activation', $target), ['reason' => 'Attempted unauthorized activation change.'])->assertForbidden();

        $this->assertDatabaseHas('users', [
            'id' => $target->id, 'name' => 'Read Only Admin', 'role' => StaffRole::Admin->value,
            'department_id' => Department::customerRelations()->id, 'is_active' => true,
        ]);
    }

    public function test_super_admin_retains_admin_management_and_admin_retains_ordinary_staff_management(): void
    {
        $admin = $this->staff(StaffRole::Admin);
        $otherAdmin = $this->staff(StaffRole::Admin, ['name' => 'Managed Admin']);
        $superAdmin = $this->staff(StaffRole::SuperAdmin);
        $ordinaryStaff = $this->staff(StaffRole::Cr, ['name' => 'Managed CR Staff']);

        $this->actingAs($admin)->put(route('staff.update', $ordinaryStaff), array_replace($this->updatePayload($ordinaryStaff), ['name' => 'Admin Updated CR Staff']))
            ->assertRedirect(route('staff.edit', $ordinaryStaff));
        $this->assertDatabaseHas('users', ['id' => $ordinaryStaff->id, 'name' => 'Admin Updated CR Staff']);

        $this->actingAs($superAdmin)->put(route('staff.update', $otherAdmin), array_replace($this->updatePayload($otherAdmin), ['name' => 'Super Admin Updated Admin']))
            ->assertRedirect(route('staff.edit', $otherAdmin));
        $this->assertDatabaseHas('users', ['id' => $otherAdmin->id, 'name' => 'Super Admin Updated Admin']);
        $this->patch(route('staff.activation', $otherAdmin), ['reason' => 'Approved account access review.'])->assertRedirect();
        $this->assertDatabaseHas('users', ['id' => $otherAdmin->id, 'is_active' => false]);
    }

    public function test_staff_search_role_and_status_filters_and_pagination_work(): void
    {
        $admin = $this->staff(StaffRole::Admin);
        $wanted = $this->staff(StaffRole::Cr, ['name' => 'Lookup Person', 'employee_id' => '000482', 'username' => 'lookup.person', 'email' => 'lookup@example.test', 'is_active' => false]);
        $this->staff(StaffRole::DepartmentStaff, ['department_id' => Department::create(['name' => 'Records', 'code' => 'REC'])->id]);

        foreach (range(1, 16) as $index) {
            $this->staff(StaffRole::Cr, ['name' => sprintf('Alpha Staff %02d', $index)]);
        }

        $this->actingAs($admin)->get(route('staff.index', ['search' => '000482', 'role' => StaffRole::Cr->value, 'status' => 'inactive']))
            ->assertOk()->assertSee('Lookup Person')->assertDontSee('Alpha Staff');
        $this->get(route('staff.index', ['search' => 'lookup@example.test']))
            ->assertOk()->assertSee('Lookup Person');

        $this->get(route('staff.index', ['page' => 1]))
            ->assertOk()->assertSee('Alpha Staff 01')->assertDontSee('Alpha Staff 16');
        $this->get(route('staff.index', ['page' => 2]))
            ->assertOk()->assertSee('Alpha Staff 16');
        $this->assertDatabaseHas('users', ['id' => $wanted->id]);
    }

    public function test_governance_page_is_separate_and_limited_to_admin_and_super_admin(): void
    {
        $admin = $this->staff(StaffRole::Admin);
        $target = $this->staff(StaffRole::Cr, ['name' => 'Promotion Candidate']);
        $request = StaffGovernanceRequest::create([
            'target_user_id' => $target->id,
            'requester_id' => $admin->id,
            'type' => 'super_admin_recommendation',
            'reason' => 'Recommendation has a sufficiently detailed explanation.',
            'status' => 'pending',
        ]);

        $this->actingAs($admin)->get(route('staff.index'))
            ->assertOk()->assertSee('Staff directory')->assertDontSee('Pending requests')->assertDontSee('Recommendation has a sufficiently detailed explanation.');
        $this->get(route('governance-requests.index'))
            ->assertOk()->assertSee('Governance requests')->assertSee('Promotion Candidate')->assertSee('Recommendation has a sufficiently detailed explanation.');
        $this->get(route('governance-requests.index'))->assertOk();

        $department = Department::create(['name' => 'Operations', 'code' => 'OPS']);
        foreach ([$this->staff(StaffRole::Cr), $this->staff(StaffRole::DepartmentStaff, ['department_id' => $department->id])] as $unauthorized) {
            $this->actingAs($unauthorized)->get(route('governance-requests.index'))->assertForbidden();
            $this->post(route('governance-requests.store'), [])->assertForbidden();
            $this->patch(route('governance-requests.review', $request), [])->assertForbidden();
        }
    }

    public function test_admin_can_submit_requests_from_governance_page_and_super_admin_can_review_them(): void
    {
        $admin = $this->staff(StaffRole::Admin);
        $target = $this->staff(StaffRole::Cr);
        $reviewer = $this->staff(StaffRole::SuperAdmin);

        $this->actingAs($admin)->post(route('governance-requests.store'), [
            'target_user_id' => $target->id,
            'type' => 'admin_promotion',
            'reason' => 'Request promotion after a strong performance review.',
        ])->assertRedirect(route('governance-requests.index'));

        $request = StaffGovernanceRequest::firstOrFail();
        $this->actingAs($reviewer)->patch(route('governance-requests.review', $request), [
            'decision' => 'approved',
            'explanation' => 'Approved after Super Admin governance review.',
        ])->assertRedirect(route('governance-requests.index'));

        $this->assertSame(StaffRole::Admin, $target->fresh()->role);
        $this->actingAs($admin)->get(route('governance-requests.index'))
            ->assertOk()->assertSee('Reviewed requests')->assertSee('Approved after Super Admin governance review.');
    }

    public function test_staff_edit_page_updates_identity_with_existing_audit_behavior(): void
    {
        $superAdmin = $this->staff(StaffRole::SuperAdmin);
        $account = $this->staff(StaffRole::Cr);

        $this->actingAs($superAdmin)->get(route('staff.edit', $account))
            ->assertOk()->assertSee('Edit staff account')->assertSee($account->employee_id);
        $this->put(route('staff.update', $account), $this->updatePayload($account))
            ->assertRedirect(route('staff.edit', $account));

        $this->assertDatabaseHas('users', ['id' => $account->id, 'name' => 'Updated Staff Identity']);
        $this->assertDatabaseHas('staff_governance_audits', ['target_user_id' => $account->id, 'action' => 'staff.identity_updated']);
    }

    private function staff(StaffRole $role, array $attributes = []): User
    {
        static $counter = 0;
        $counter++;

        return User::factory()->create(array_merge([
            'employee_id' => 'SM-'.$counter,
            'name' => 'Staff Member '.$counter,
            'username' => 'staff-member-'.$counter,
            'email' => 'staff-member-'.$counter.'@example.test',
            'password' => 'staff-management-test-password',
            'role' => $role,
            'department_id' => $role === StaffRole::Admin ? Department::customerRelations()->id : null,
        ], $attributes));
    }

    private function updatePayload(User $staff): array
    {
        return [
            'employee_id' => $staff->employee_id,
            'name' => 'Updated Staff Identity',
            'username' => $staff->username,
            'email' => $staff->email,
            'role' => $staff->role->value,
            'department_id' => $staff->department_id,
        ];
    }
}
