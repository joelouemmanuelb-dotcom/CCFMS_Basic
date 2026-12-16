<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Tests\TestCase;

class StaffAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_predefined_staff_roles_are_recognized_and_can_authenticate(): void
    {
        $department = Department::create(['name' => 'Loans', 'code' => 'LOANS']);

        foreach (StaffRole::cases() as $role) {
            $user = User::create([
                'employee_id' => 'ID-'.$role->value,
                'name' => $role->name,
                'username' => 'user-'.$role->value,
                'email' => $role->value.'@example.test',
                'password' => 'secret-password',
                'role' => $role,
                'department_id' => match ($role) {
                    StaffRole::DepartmentStaff, StaffRole::Admin => $department->id,
                    StaffRole::Cr => Department::customerRelations()->id,
                    default => null,
                },
            ]);

            $this->assertSame($role, $user->role);
            $this->assertTrue(Hash::check('secret-password', $user->password));
            Auth::logout();
            $this->assertTrue(Auth::attempt(['email' => $user->email, 'password' => 'secret-password']));
            $this->assertTrue(Auth::check());
        }
    }

    public function test_admin_requires_a_department_and_cr_is_assigned_to_its_canonical_department(): void
    {
        try {
            User::create([
                'employee_id' => 'ID-admin-no-department',
                'name' => StaffRole::Admin->name,
                'username' => 'user-admin',
                'email' => 'admin@example.test',
                'password' => 'secret-password',
                'role' => StaffRole::Admin,
            ]);
            $this->fail('An Admin account without a department must be rejected.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        $cr = User::create(['employee_id' => 'ID-cr-auto', 'name' => 'CR Staff', 'username' => 'cr-auto', 'email' => 'cr-auto@example.test', 'password' => 'secret-password', 'role' => StaffRole::Cr]);
        $this->assertSame(Department::customerRelations()->id, $cr->department_id);
    }

    public function test_department_staff_cannot_be_created_without_department_assignment(): void
    {
        $this->expectException(InvalidArgumentException::class);
        User::create([
            'employee_id' => 'STAFF-1',
            'name' => 'Staff',
            'username' => 'staff',
            'email' => 'staff@example.test',
            'password' => 'secret-password',
            'role' => StaffRole::DepartmentStaff,
        ]);
    }

    public function test_governance_permissions_are_separated_by_actor_role_and_target(): void
    {
        $department = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $ordinary = User::factory()->create(['role' => StaffRole::Cr]);
        $adminTarget = User::factory()->create(['role' => StaffRole::Admin, 'department_id' => Department::customerRelations()->id]);
        $superTarget = User::factory()->create(['role' => StaffRole::SuperAdmin]);

        foreach (StaffRole::cases() as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'department_id' => match ($role) {
                    StaffRole::DepartmentStaff => $department->id,
                    StaffRole::Admin => Department::customerRelations()->id,
                    default => null,
                },
            ]);

            $this->assertSame($role === StaffRole::SuperAdmin, Gate::forUser($user)->allows('create-staff-accounts'));
            $this->assertSame(in_array($role, [StaffRole::Admin, StaffRole::SuperAdmin], true), Gate::forUser($user)->allows('manage-staff-identity', $ordinary));
            $this->assertSame($role === StaffRole::SuperAdmin, Gate::forUser($user)->allows('manage-staff-identity', $adminTarget));
            $this->assertFalse(Gate::forUser($user)->allows('manage-staff-identity', $superTarget));
            $this->assertSame(in_array($role, [StaffRole::Admin, StaffRole::SuperAdmin], true), Gate::forUser($user)->allows('manage-staff-roles', $ordinary));
            $this->assertSame(in_array($role, [StaffRole::Admin, StaffRole::SuperAdmin], true), Gate::forUser($user)->allows('manage-staff-departments', $ordinary));
            $this->assertSame($role === StaffRole::SuperAdmin, Gate::forUser($user)->allows('manage-staff-activation', $adminTarget));
            $this->assertFalse(Gate::forUser($user)->allows('manage-staff-activation', $superTarget));
            $this->assertSame($role === StaffRole::SuperAdmin, Gate::forUser($user)->allows('protect-super-admin-account', $superTarget));
            $this->assertSame($role === StaffRole::Admin, Gate::forUser($user)->allows('submit-promotion-requests'));
            $this->assertSame(in_array($role, [StaffRole::Admin, StaffRole::SuperAdmin], true), Gate::forUser($user)->allows('view-governance-audit'));
        }
    }

    public function test_department_staff_can_only_access_their_assigned_department(): void
    {
        $assigned = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $other = Department::create(['name' => 'Operations', 'code' => 'OPS']);
        $staff = User::factory()->create([
            'role' => StaffRole::DepartmentStaff,
            'department_id' => $assigned->id,
        ]);

        $this->assertTrue(Gate::forUser($staff)->allows('access-department', $assigned));
        $this->assertFalse(Gate::forUser($staff)->allows('access-department', $other));
        $this->assertTrue(Gate::forUser(User::factory()->create(['role' => StaffRole::Admin, 'department_id' => Department::customerRelations()->id]))->allows('access-department', $other));
    }

    public function test_every_active_staff_role_can_access_staff_submission_and_inactive_staff_cannot(): void
    {
        $department = Department::create(['name' => 'Loans', 'code' => 'LOANS']);

        foreach (StaffRole::cases() as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'department_id' => match ($role) {
                    StaffRole::DepartmentStaff => $department->id,
                    StaffRole::Admin => Department::customerRelations()->id,
                    default => null,
                },
            ]);
            $this->assertTrue(Gate::forUser($user)->allows('access-staff-submission'));
        }

        $inactive = User::factory()->create(['role' => StaffRole::Admin, 'department_id' => Department::customerRelations()->id, 'is_active' => false]);
        $this->assertFalse(Gate::forUser($inactive)->allows('access-staff-submission'));
    }
}
