<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\Department;
use App\Models\StaffGovernanceAudit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrivateAccountHistoryTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    public function test_every_user_can_view_only_their_own_profile_and_password_history(): void
    {
        $owner = $this->staff(StaffRole::Admin);
        $other = $this->staff(StaffRole::Admin);
        $this->event($owner, 'staff.profile_updated', ['name' => 'OWNER_PRIVATE_PROFILE_MARKER'], ['name' => 'Updated Owner']);
        $this->event($owner, 'staff.password_changed', ['password_changed' => false], ['password_changed' => true]);
        $this->event($other, 'staff.profile_updated', ['name' => 'OTHER_PRIVATE_PROFILE_MARKER'], ['name' => 'Updated Other']);

        $this->actingAs($owner)->get(route('profile.history'))
            ->assertOk()->assertSee('OWNER_PRIVATE_PROFILE_MARKER')->assertSee('Password changed')
            ->assertDontSee('OTHER_PRIVATE_PROFILE_MARKER')->assertDontSee('safe-password');
    }

    public function test_admin_cannot_view_other_users_private_events_in_governance_or_dashboard(): void
    {
        $admin = $this->staff(StaffRole::Admin);
        $otherAdmin = $this->staff(StaffRole::Admin);
        $ordinaryStaff = $this->staff(StaffRole::Cr);
        $this->event($otherAdmin, 'staff.profile_updated', ['email' => 'OTHER_ADMIN_PRIVATE_MARKER'], ['email' => 'hidden@example.test']);
        $this->event($otherAdmin, 'staff.password_changed', ['password_changed' => false], ['password_changed' => true]);
        $this->event($ordinaryStaff, 'staff.profile_updated', ['name' => 'ORDINARY_PRIVATE_MARKER'], ['name' => 'Hidden Ordinary']);
        StaffGovernanceAudit::create([
            'actor_id' => $admin->id,
            'target_user_id' => $ordinaryStaff->id,
            'action' => 'staff.department_changed',
            'before_values' => ['department_id' => 2],
            'after_values' => ['department_id' => 3],
            'reason' => 'UNRELATED_GOVERNANCE_HISTORY_REMAINS_VISIBLE',
        ]);

        $this->actingAs($admin)->get(route('governance-requests.index'))
            ->assertOk()->assertDontSee('OTHER_ADMIN_PRIVATE_MARKER')->assertDontSee('ORDINARY_PRIVATE_MARKER')
            ->assertDontSee('Password changed')->assertDontSee('hidden@example.test')
            ->assertSee('UNRELATED_GOVERNANCE_HISTORY_REMAINS_VISIBLE');
        $this->get(route('dashboard'))->assertOk()
            ->assertDontSee('OTHER_ADMIN_PRIVATE_MARKER')->assertDontSee('ORDINARY_PRIVATE_MARKER');
        $this->get(route('staff.private-history', $otherAdmin->id))->assertForbidden();
        $this->get(route('staff.private-history', $ordinaryStaff->id))->assertForbidden();
    }

    public function test_customer_relations_and_department_staff_cannot_view_another_users_private_history(): void
    {
        $target = $this->staff(StaffRole::Admin);
        $cr = $this->staff(StaffRole::Cr);
        $department = Department::create(['name' => 'History Test Department', 'code' => 'HIST']);
        $departmentStaff = $this->staff(StaffRole::DepartmentStaff, $department->id);

        foreach ([$cr, $departmentStaff] as $viewer) {
            $this->actingAs($viewer)->get(route('staff.private-history', $target->id))->assertForbidden();
            $this->get(route('profile.history'))->assertOk();
        }
    }

    public function test_super_admin_can_view_private_history_for_any_account(): void
    {
        $superAdmin = $this->staff(StaffRole::SuperAdmin);
        $target = $this->staff(StaffRole::Admin);
        $this->event($target, 'staff.profile_updated', ['name' => 'SUPERADMIN_VISIBLE_PRIVATE_MARKER'], ['name' => 'Updated Target']);
        $this->event($target, 'staff.password_changed', ['password_changed' => false], ['password_changed' => true]);

        $this->actingAs($superAdmin)->get(route('staff.private-history', $target->id))
            ->assertOk()->assertSee('SUPERADMIN_VISIBLE_PRIVATE_MARKER')->assertSee('Password changed')
            ->assertDontSee('safe-password');
    }

    private function event(User $owner, string $action, array $before, array $after): void
    {
        StaffGovernanceAudit::create([
            'actor_id' => $owner->id,
            'target_user_id' => $owner->id,
            'action' => $action,
            'before_values' => $before,
            'after_values' => $after,
        ]);
    }

    private function staff(StaffRole $role, ?int $departmentId = null): User
    {
        $number = ++$this->sequence;
        if (in_array($role, [StaffRole::Admin, StaffRole::Cr], true)) {
            $departmentId = Department::customerRelations()->id;
        }
        if ($role === StaffRole::DepartmentStaff && $departmentId === null) {
            $departmentId = Department::customerRelations()->id;
        }

        return User::create([
            'employee_id' => 'PRIVATE-EMP-'.$number,
            'name' => 'Private History User '.$number,
            'username' => 'private-user-'.$number,
            'email' => 'private-mail-'.$number.'@example.test',
            'password' => 'safe-password',
            'role' => $role,
            'department_id' => $role === StaffRole::SuperAdmin ? null : $departmentId,
            'is_active' => true,
        ]);
    }
}
