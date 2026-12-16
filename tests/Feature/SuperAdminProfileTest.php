<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\Department;
use App\Models\PrivateAccountChangeHistory;
use App\Models\StaffGovernanceAudit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SuperAdminProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_view_profile_and_only_edit_personal_information(): void
    {
        $super = $this->staff(StaffRole::SuperAdmin);
        $this->actingAs($super)->get(route('profile.show'))
            ->assertOk()->assertSee('Employee ID')->assertSee($super->employee_id)
            ->assertSee('Role')->assertSee('Super Admin')->assertSee('Active')
            ->assertSee('Dashboard')->assertSee(route('profile.password.update'))
            ->assertDontSee($super->password);

        $this->patch(route('profile.update'), [
            'name' => 'Updated Super Admin', 'username' => 'updated.super', 'email' => 'updated.super@example.test',
        ])->assertRedirect()->assertSessionHas('status');

        $this->assertDatabaseHas('users', ['id' => $super->id, 'name' => 'Updated Super Admin', 'username' => 'updated.super', 'email' => 'updated.super@example.test', 'employee_id' => $super->employee_id, 'role' => StaffRole::SuperAdmin->value, 'is_active' => true]);
        $audit = PrivateAccountChangeHistory::where('event_type', 'staff.profile_updated')->firstOrFail();
        $this->assertSame($super->id, $audit->user_id);
        $this->assertSame('Original Super Admin', $audit->before_values['name']);
        $this->assertSame('Updated Super Admin', $audit->after_values['name']);
        $this->assertStringNotContainsString($super->password, $audit->toJson());
        $this->assertDatabaseMissing('system_history_events', ['event_type' => 'staff.profile_updated']);
        $this->assertDatabaseMissing('staff_governance_audits', ['action' => 'staff.profile_updated']);
    }

    public function test_profile_rejects_attempts_to_change_employee_id_role_or_activation(): void
    {
        $super = $this->staff(StaffRole::SuperAdmin);
        $this->actingAs($super)->patch(route('profile.update'), [
            'name' => 'Manipulated', 'username' => 'manipulated', 'email' => 'manipulated@example.test',
            'employee_id' => 'EMP-999', 'role' => StaffRole::Admin->value, 'is_active' => false,
        ])->assertSessionHasErrors(['employee_id', 'role', 'is_active']);

        $this->assertSame('Original Super Admin', $super->fresh()->name);
        $this->assertSame(StaffRole::SuperAdmin, $super->fresh()->role);
        $this->assertTrue($super->fresh()->is_active);
        $this->assertDatabaseMissing('staff_governance_audits', ['action' => 'staff.profile_updated']);
    }

    public function test_each_staff_role_can_access_its_own_profile_and_password_controls(): void
    {
        $this->get(route('profile.show'))->assertRedirect(route('login'));
        $department = Department::create(['name' => 'Support', 'code' => 'SUPPORT']);
        foreach ([
            [StaffRole::Admin, []], [StaffRole::Cr, []], [StaffRole::DepartmentStaff, ['department_id' => $department->id]],
        ] as [$role, $attributes]) {
            $user = $this->staff($role, $attributes);
            $this->actingAs($user)->get(route('profile.show'))->assertOk()->assertSee($user->employee_id);
            $this->patch(route('profile.update'), ['name' => 'Nope '.$user->id, 'username' => 'nope'.$user->id, 'email' => 'nope'.$user->id.'@example.test'])->assertRedirect();
            $this->patch(route('profile.password.update'), ['current_password' => 'original-password', 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123'])->assertRedirect();
        }
    }

    public function test_password_change_requires_correct_current_password_and_confirmation(): void
    {
        $super = $this->staff(StaffRole::SuperAdmin);
        $this->actingAs($super)->patch(route('profile.password.update'), [
            'current_password' => 'wrong-password', 'password' => 'new-secure-password', 'password_confirmation' => 'new-secure-password',
        ])->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check('original-password', $super->fresh()->password));

        $this->patch(route('profile.password.update'), [
            'current_password' => 'original-password', 'password' => 'new-secure-password', 'password_confirmation' => 'different-password',
        ])->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('original-password', $super->fresh()->password));

        $this->patch(route('profile.password.update'), [
            'current_password' => 'original-password', 'password' => 'new-secure-password', 'password_confirmation' => 'new-secure-password',
        ])->assertRedirect()->assertSessionHas('status');

        $fresh = $super->fresh();
        $this->assertTrue(Hash::check('new-secure-password', $fresh->password));
        $this->assertFalse(Hash::check('original-password', $fresh->password));
        $this->assertSame(StaffRole::SuperAdmin, $fresh->role);
        $this->assertTrue($fresh->is_active);
        $this->assertAuthenticatedAs($fresh);
        $audit = PrivateAccountChangeHistory::where('event_type', 'staff.password_changed')->firstOrFail();
        $this->assertStringNotContainsString('new-secure-password', $audit->toJson());
        $this->assertStringNotContainsString($fresh->password, $audit->toJson());
        $this->assertSame(['password_changed' => false], $audit->before_values);
        $this->assertSame(['password_changed' => true], $audit->after_values);
        $this->assertDatabaseMissing('system_history_events', ['event_type' => 'staff.password_changed']);
    }

    private function staff(StaffRole $role, array $attributes = []): User
    {
        static $n = 0; $n++;
        return User::create(array_merge([
            'employee_id' => 'PROFILE-'.$n, 'name' => $role === StaffRole::SuperAdmin ? 'Original Super Admin' : 'Staff '.$n,
            'username' => 'profile'.$n, 'email' => 'profile'.$n.'@example.test', 'password' => 'original-password',
            'role' => $role, 'department_id' => $role === StaffRole::Admin ? \App\Models\Department::customerRelations()->id : null, 'is_active' => true,
        ], $attributes));
    }
}
