<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffDepartmentPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_roles_require_their_authoritative_department_assignment(): void
    {
        $superAdmin = User::factory()->create(['role' => StaffRole::SuperAdmin]);
        $this->actingAs($superAdmin);

        $base = ['employee_id' => 'POLICY-01', 'name' => 'Policy Staff', 'username' => 'policy.staff', 'email' => 'policy@example.test', 'password' => 'long-enough-password'];
        $this->post(route('staff.store'), $base + ['role' => StaffRole::Admin->value])
            ->assertRedirect()->assertSessionHasErrors(['department_id' => 'Please select a department for this account.']);
        $this->assertDatabaseMissing('users', ['employee_id' => 'POLICY-01']);

        $this->post(route('staff.store'), array_merge($base, ['role' => StaffRole::Cr->value]))
            ->assertRedirect(route('staff.index'));
        $canonical = Department::customerRelations();
        $this->assertNotNull($canonical);
        $this->assertDatabaseHas('users', ['employee_id' => 'POLICY-01', 'role' => 'cr', 'department_id' => $canonical->id]);
        $this->assertSame(1, Department::where('is_customer_relations', true)->count());
    }

    public function test_cr_cannot_be_assigned_elsewhere_and_super_admin_cannot_have_a_department(): void
    {
        $superAdmin = User::factory()->create(['role' => StaffRole::SuperAdmin]);
        $other = Department::create(['name' => 'Operations', 'code' => 'OPS']);
        $this->actingAs($superAdmin);
        $payload = ['employee_id' => 'POLICY-02', 'name' => 'Other Staff', 'username' => 'other.staff', 'email' => 'other@example.test', 'password' => 'long-enough-password'];

        $this->post(route('staff.store'), $payload + ['role' => StaffRole::Cr->value, 'department_id' => $other->id])
            ->assertRedirect()->assertSessionHasErrors(['department_id' => 'Customer Relations accounts must belong to the Customer Relations department.']);
        $this->post(route('staff.store'), $payload + ['role' => StaffRole::SuperAdmin->value, 'department_id' => $other->id])
            ->assertRedirect()->assertSessionHasErrors(['department_id' => 'Super Admin accounts cannot be assigned to a department.']);
        $this->assertDatabaseMissing('users', ['employee_id' => 'POLICY-02']);
    }

    public function test_changing_staff_role_to_cr_assigns_canonical_department(): void
    {
        $superAdmin = User::factory()->create(['role' => StaffRole::SuperAdmin]);
        $department = Department::create(['name' => 'Operations', 'code' => 'OPS']);
        $staff = User::factory()->create(['role' => StaffRole::DepartmentStaff, 'department_id' => $department->id]);
        $this->actingAs($superAdmin)->put(route('staff.update', $staff), [
            'employee_id' => $staff->employee_id, 'name' => $staff->name, 'username' => $staff->username,
            'email' => $staff->email, 'role' => StaffRole::Cr->value, 'reason' => 'Role change approved by governance.',
        ])->assertRedirect(route('staff.edit', $staff));

        $this->assertSame(StaffRole::Cr, $staff->fresh()->role);
        $this->assertSame(Department::customerRelations()->id, $staff->fresh()->department_id);
    }

    public function test_staff_assignment_options_keep_the_marked_cr_department_and_hide_an_unmarked_duplicate(): void
    {
        $canonical = Department::customerRelations();
        $duplicate = Department::create(['name' => ' customer relations ', 'code' => 'CR-OLD']);
        $superAdmin = User::factory()->create(['role' => StaffRole::SuperAdmin]);
        $staff = User::factory()->create(['role' => StaffRole::DepartmentStaff, 'department_id' => $canonical->id]);
        $canonicalOption = '<option value="'.$canonical->id.'"';
        $duplicateOption = '<option value="'.$duplicate->id.'"';

        $this->actingAs($superAdmin)->get(route('staff.create'))
            ->assertOk()->assertSee($canonicalOption, false)->assertDontSee($duplicateOption, false);
        $this->get(route('staff.edit', $staff))
            ->assertOk()->assertSee($canonicalOption, false)->assertDontSee($duplicateOption, false);
    }

    public function test_unmarked_cr_duplicate_is_rejected_for_new_assignment_and_labeled_for_existing_assignment(): void
    {
        $duplicate = Department::create(['name' => 'Customer Relations', 'code' => 'CR-LEGACY']);
        $superAdmin = User::factory()->create(['role' => StaffRole::SuperAdmin]);
        $this->actingAs($superAdmin)->post(route('staff.store'), [
            'employee_id' => 'DUPLICATE-NEW-01', 'name' => 'New Assignment', 'username' => 'new-assignment-01',
            'email' => 'new-assignment-01@example.test', 'password' => 'long-enough-password',
            'role' => StaffRole::DepartmentStaff->value, 'department_id' => $duplicate->id,
        ])->assertRedirect()->assertSessionHasErrors('department_id');
        $this->assertDatabaseMissing('users', ['employee_id' => 'DUPLICATE-NEW-01']);

        $legacyStaff = User::factory()->create(['role' => StaffRole::DepartmentStaff, 'department_id' => $duplicate->id]);
        $this->get(route('staff.edit', $legacyStaff))->assertOk()
            ->assertSee('unmarked duplicate, existing assignment only');
        $this->put(route('staff.update', $legacyStaff), [
            'employee_id' => $legacyStaff->employee_id, 'name' => $legacyStaff->name,
            'username' => $legacyStaff->username, 'email' => $legacyStaff->email,
            'role' => StaffRole::DepartmentStaff->value, 'department_id' => $duplicate->id,
        ])->assertRedirect(route('staff.edit', $legacyStaff));
        $this->assertDatabaseHas('users', ['id' => $legacyStaff->id, 'department_id' => $duplicate->id]);
    }
}
