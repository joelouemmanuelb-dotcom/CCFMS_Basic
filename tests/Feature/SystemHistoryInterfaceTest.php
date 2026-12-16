<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\CustomerRelationsPermissionGrant;
use App\Models\Department;
use App\Models\SystemHistoryEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemHistoryInterfaceTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    public function test_super_admin_can_view_system_wide_history_and_safe_details(): void
    {
        $viewer = $this->staff(StaffRole::SuperAdmin);
        $finance = Department::create(['name' => 'Finance', 'code' => 'FIN']);
        $event = $this->event('department.updated', $finance, $viewer, details: [
            'changed_fields' => ['name'], 'before' => ['name' => 'Old Finance'], 'after' => ['name' => 'Finance'],
        ]);

        $this->actingAs($viewer)->get(route('system-history.index'))
            ->assertOk()->assertSee('Unified System History')->assertSee('Finance')->assertSee('Updated department details: Name');
        $this->get(route('system-history.index', [
            'domain' => 'department', 'type' => 'department.updated', 'department_id' => $finance->id,
            'actor_id' => $viewer->id, 'from' => now('Asia/Manila')->toDateString(), 'to' => now('Asia/Manila')->toDateString(),
        ]))->assertOk()->assertSee('Finance');
        $this->get(route('system-history.show', $event->id))->assertOk()
            ->assertSee('Old Finance')->assertSee('Finance')->assertDontSee('private-source-');
    }

    public function test_admin_sees_operational_and_own_request_activity_but_not_private_or_super_admin_governance_events(): void
    {
        $admin = $this->staff(StaffRole::Admin);
        $otherAdmin = $this->staff(StaffRole::Admin);
        $department = $admin->department;
        $operational = $this->event('department.created', $department, $admin);
        $ownRequest = $this->event('governance.admin_account_change_requested', $department, $admin, $admin, ['request_id' => 11, 'changed_fields' => ['name']]);
        $otherRequest = $this->event('governance.admin_account_change_requested', $department, $otherAdmin, $otherAdmin, ['request_id' => 12, 'changed_fields' => ['name']]);
        $restricted = $this->event('governance.approved', $department, $this->staff(StaffRole::SuperAdmin), $admin, ['request_id' => 13, 'request_type' => 'admin_promotion']);
        $private = $this->event('staff.profile_updated', $department, $otherAdmin, $otherAdmin);

        $this->actingAs($admin)->get(route('system-history.index'))
            ->assertOk()->assertSee('Created a department')->assertSee('Submitted an Admin account change request')
            ->assertDontSee('staff.profile_updated');
        $this->get(route('system-history.show', $private->id))->assertNotFound();
        $this->get(route('system-history.show', $restricted->id))->assertNotFound();
        $this->get(route('system-history.show', $otherRequest->id))->assertNotFound();
    }

    public function test_customer_relations_sees_only_canonical_department_events_and_cannot_expand_scope_with_filters(): void
    {
        $cr = $this->staff(StaffRole::Cr);
        $unrelatedDepartment = Department::create(['name' => 'Loans', 'code' => 'LOAN']);
        $allowed = $this->event('department.updated', $cr->department, $cr, details: ['changed_fields' => ['name']]);
        $denied = $this->event('department.created', $unrelatedDepartment, $cr);

        $this->actingAs($cr)->get(route('system-history.index'))
            ->assertOk()->assertSee('Updated department details')->assertDontSee('Loans')->assertSee(route('system-history.index'), false);
        $this->get(route('system-history.show', $denied->id))->assertNotFound();
        $this->get(route('system-history.index', ['department_id' => $unrelatedDepartment->id]))->assertSessionHasErrors('department_id');
    }

    public function test_department_staff_sees_only_current_department_operational_events(): void
    {
        $department = Department::create(['name' => 'Loans', 'code' => 'LOAN']);
        $otherDepartment = Department::create(['name' => 'Finance', 'code' => 'FIN']);
        $staff = $this->staff(StaffRole::DepartmentStaff, $department);
        $allowed = $this->event('department.updated', $department, $staff, details: ['changed_fields' => ['name']]);
        $denied = $this->event('department.created', $otherDepartment, $staff);
        $privateMessage = $this->event('message.created', $department, $staff);

        $this->actingAs($staff)->get(route('system-history.index'))
            ->assertOk()->assertSee($allowed->event_type)->assertDontSee('Finance')->assertDontSee($privateMessage->event_type);
        $this->get(route('system-history.show', $denied->id))->assertNotFound();
        $this->get(route('system-history.show', $privateMessage->id))->assertNotFound();
        $this->get(route('system-history.index', ['department_id' => $otherDepartment->id]))->assertSessionHasErrors('department_id');
        $this->get(route('system-history.index', ['actor_id' => $staff->id]))->assertSessionHasErrors('actor_id');
    }

    public function test_cr_department_staff_permission_revocation_removes_cr_permission_events_immediately(): void
    {
        $department = Department::customerRelations();
        $admin = $this->staff(StaffRole::Admin, $department);
        $staff = $this->staff(StaffRole::DepartmentStaff, $department);
        $grant = CustomerRelationsPermissionGrant::create([
            'user_id' => $staff->id, 'department_id' => $department->id, 'scope' => 'department_events',
            'granted_by' => $admin->id, 'grant_reason' => 'Temporary CR event access for audit review.',
            'granted_at' => now('UTC'), 'status' => 'active',
        ]);
        $event = $this->event('permission.granted', $department, $admin, $staff, ['grant_id' => $grant->id, 'scope' => 'department_events']);

        $this->actingAs($staff)->get(route('system-history.index'))->assertOk()->assertSee('Granted Customer Relations scope');
        $grant->update(['status' => 'revoked', 'revoked_by' => $admin->id, 'revoked_at' => now('UTC')]);
        $this->get(route('system-history.index'))->assertOk()->assertDontSee('Granted Customer Relations scope');
        $this->get(route('system-history.show', $event->id))->assertNotFound();
    }

    public function test_transfer_is_visible_to_destination_department_only_with_both_historical_labels(): void
    {
        $oldDepartment = Department::create(['name' => 'Operations', 'code' => 'OPS']);
        $newDepartment = Department::create(['name' => 'Treasury', 'code' => 'TRY']);
        $destinationStaff = $this->staff(StaffRole::DepartmentStaff, $newDepartment);
        $formerStaff = $this->staff(StaffRole::DepartmentStaff, $oldDepartment);
        $event = $this->event('staff.department_changed', $newDepartment, $destinationStaff, $destinationStaff,
            ['before_department_id' => $oldDepartment->id, 'after_department_id' => $newDepartment->id],
            $oldDepartment, $newDepartment);

        $this->actingAs($destinationStaff)->get(route('system-history.show', $event->id))
            ->assertOk()->assertSee('Operations → Treasury');
        $this->actingAs($formerStaff)->get(route('system-history.show', $event->id))->assertNotFound();
    }

    public function test_search_and_pagination_preserve_department_scope(): void
    {
        $department = Department::create(['name' => 'Audit', 'code' => 'AUD']);
        $otherDepartment = Department::create(['name' => 'Legal', 'code' => 'LEG']);
        $staff = $this->staff(StaffRole::DepartmentStaff, $department);
        for ($index = 0; $index < 27; $index++) {
            $this->event('department.updated', $department, $staff, details: ['changed_fields' => ['name']]);
        }
        $this->event('department.updated', $otherDepartment, $staff, details: ['changed_fields' => ['name']]);

        $this->actingAs($staff)->get(route('system-history.index', ['q' => $staff->name]))
            ->assertOk()->assertSee($staff->name)->assertDontSee('Legal');
        $this->get(route('system-history.index', ['page' => 2]))
            ->assertOk()->assertDontSee('Legal');
    }

    public function test_private_events_remain_separate_and_empty_history_has_a_clear_state(): void
    {
        $admin = $this->staff(StaffRole::Admin);
        $this->event('staff.password_changed', $admin->department, $admin, $admin);

        $this->actingAs($admin)->get(route('system-history.index'))
            ->assertOk()->assertSee('No matching history')->assertDontSee('Password changed');
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Password changed');
    }

    private function event(
        string $type,
        Department $department,
        User $actor,
        ?User $subject = null,
        array $details = [],
        ?Department $previous = null,
        ?Department $new = null,
    ): SystemHistoryEvent {
        $snapshot = fn (User $user): array => [
            'id' => $user->id, 'name' => $user->name, 'username' => $user->username,
            'role' => $user->role->value, 'is_active' => $user->is_active,
        ];
        $departmentSnapshot = fn (?Department $item): ?array => $item ? [
            'id' => $item->id, 'name' => $item->name, 'code' => $item->code, 'is_active' => $item->is_active,
        ] : null;

        return SystemHistoryEvent::query()->create([
            'event_type' => $type,
            'event_domain' => str_starts_with($type, 'permission.') ? 'cr_permissions' : (str_starts_with($type, 'governance.') ? 'governance' : (str_starts_with($type, 'message.') ? 'messaging' : (str_starts_with($type, 'department.') ? 'department' : 'staff'))),
            'occurred_at' => now('UTC'),
            'actor_user_id' => $actor->id,
            'actor_snapshot' => $snapshot($actor),
            'subject_user_id' => $subject?->id,
            'subject_snapshot' => $subject ? $snapshot($subject) : null,
            'department_id' => $department->id,
            'department_snapshot' => $departmentSnapshot($department),
            'previous_department_id' => $previous?->id,
            'previous_department_snapshot' => $departmentSnapshot($previous),
            'new_department_id' => $new?->id,
            'new_department_snapshot' => $departmentSnapshot($new),
            'details' => $details,
            'source_type' => 'test_fixture',
            'source_id' => 'private-source-'.(++$this->sequence),
            'correlation_id' => null,
            'deduplication_key' => 'history-fixture-'.$this->sequence,
            'created_at' => now('UTC'),
        ]);
    }

    private function staff(StaffRole $role, ?Department $department = null): User
    {
        $number = ++$this->sequence;
        $department ??= $role === StaffRole::SuperAdmin ? null : Department::customerRelations();

        return User::factory()->create([
            'employee_id' => 'HISTORY-EMP-'.$number, 'name' => 'History User '.$number,
            'username' => 'history-user-'.$number, 'email' => 'history-'.$number.'@example.test',
            'role' => $role, 'department_id' => $role === StaffRole::SuperAdmin ? null : $department?->id,
            'is_active' => true,
        ]);
    }
}
