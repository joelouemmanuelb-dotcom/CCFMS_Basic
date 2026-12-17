<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\Department;
use App\Models\SystemHistoryEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\QueryException;
use Tests\TestCase;

class DepartmentManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_view_and_create_a_department(): void
    {
        $superAdmin = $this->staff(StaffRole::SuperAdmin);

        $this->actingAs($superAdmin)->get(route('departments.index'))
            ->assertOk()
            ->assertSee('Department management')
            ->assertSee('Add department');

        $this->actingAs($superAdmin)->post(route('departments.store'), ['name' => 'Water Services', 'code' => ' wsd '])
            ->assertRedirect(route('departments.index'))
            ->assertSessionHas('status', 'Department created.');

        $department = Department::where('code', 'WSD')->firstOrFail();
        $this->assertTrue($department->is_active);
        $this->assertDatabaseHas('system_history_events', [
            'event_type' => 'department.created', 'department_id' => $department->id, 'source_id' => (string) $department->id,
        ]);
    }

    public function test_department_name_and_code_are_required_and_codes_are_unique_without_case_sensitivity(): void
    {
        $superAdmin = $this->staff(StaffRole::SuperAdmin);
        Department::create(['name' => 'Accounting', 'code' => 'ACC']);

        $this->actingAs($superAdmin)->post(route('departments.store'), ['name' => 'Treasury', 'code' => 'acc'])
            ->assertSessionHasErrors('code');

        $this->actingAs($superAdmin)->post(route('departments.store'), ['name' => '   ', 'code' => '   '])
            ->assertSessionHasErrors(['name', 'code']);

        $this->assertSame(2, Department::count());
    }

    public function test_duplicate_department_name_comparison_is_case_insensitive(): void
    {
        $superAdmin = $this->staff(StaffRole::SuperAdmin);
        Department::create(['name' => 'Operations', 'code' => 'OPS']);

        $this->promptForDuplicateNameConfirmation($superAdmin, 'oPeRaTiOnS', 'OPS2');

        $this->assertSame(2, Department::count());
        $this->assertDatabaseMissing('departments', ['code' => 'OPS2']);
    }

    public function test_duplicate_department_name_comparison_trims_leading_and_trailing_whitespace(): void
    {
        $superAdmin = $this->staff(StaffRole::SuperAdmin);
        Department::create(['name' => "\tOperations \n", 'code' => 'OPS']);

        $this->promptForDuplicateNameConfirmation($superAdmin, '  Operations   ', 'OPS2');

        $this->assertSame(2, Department::count());
        $this->assertDatabaseMissing('departments', ['code' => 'OPS2']);
    }

    public function test_duplicate_department_name_can_be_created_after_server_confirmation(): void
    {
        $superAdmin = $this->staff(StaffRole::SuperAdmin);
        Department::create(['name' => 'Operations', 'code' => 'OPS']);
        $token = $this->promptForDuplicateNameConfirmation($superAdmin, 'operations', 'OPS2');

        $this->actingAs($superAdmin)->post(route('departments.store'), [
            'name' => 'operations', 'code' => 'OPS2', 'duplicate_name_confirmation_token' => $token,
        ])->assertRedirect(route('departments.index'))->assertSessionHas('status', 'Department created.');

        $this->assertSame(2, Department::whereRaw('LOWER(TRIM(name)) = ?', ['operations'])->count());
        $this->assertDatabaseHas('departments', ['name' => 'operations', 'code' => 'OPS2']);
    }

    public function test_cancelling_duplicate_name_confirmation_does_not_create_a_department(): void
    {
        $superAdmin = $this->staff(StaffRole::SuperAdmin);
        Department::create(['name' => 'Operations', 'code' => 'OPS']);

        $this->promptForDuplicateNameConfirmation($superAdmin, 'Operations', 'OPS2');

        $this->assertSame(2, Department::count());
        $this->assertDatabaseMissing('departments', ['code' => 'OPS2']);
    }

    public function test_duplicate_department_code_is_rejected_even_with_a_valid_name_confirmation(): void
    {
        $superAdmin = $this->staff(StaffRole::SuperAdmin);
        Department::create(['name' => 'Operations', 'code' => 'OPS']);
        $token = $this->promptForDuplicateNameConfirmation($superAdmin, 'Operations', 'OPS2');

        $this->actingAs($superAdmin)->post(route('departments.store'), [
            'name' => 'Operations', 'code' => 'ops', 'duplicate_name_confirmation_token' => $token,
        ])->assertSessionHasErrors('code');

        $this->assertSame(2, Department::count());
        $this->assertDatabaseMissing('departments', ['code' => 'OPS2']);
    }

    public function test_customer_relations_duplicate_name_confirmation_does_not_change_the_protected_department(): void
    {
        $superAdmin = $this->staff(StaffRole::SuperAdmin);
        $customerRelations = Department::customerRelations();
        $token = $this->promptForDuplicateNameConfirmation($superAdmin, ' customer relations ', 'CR2');

        $this->actingAs($superAdmin)->post(route('departments.store'), [
            'name' => 'Customer Relations', 'code' => 'CR2', 'duplicate_name_confirmation_token' => $token,
        ])->assertRedirect(route('departments.index'));

        $this->assertDatabaseHas('departments', [
            'id' => $customerRelations->id,
            'name' => 'Customer Relations',
            'code' => 'CR',
            'is_customer_relations' => true,
            'is_active' => true,
        ]);
        $duplicate = Department::where('code', 'CR2')->firstOrFail();
        $this->assertFalse($duplicate->is_customer_relations);
        $this->assertTrue(Department::availableForStaffAssignment()->whereKey($customerRelations->id)->exists());
        $this->assertFalse(Department::availableForStaffAssignment()->whereKey($duplicate->id)->exists());
    }

    public function test_duplicate_department_name_requires_a_valid_server_confirmation_token(): void
    {
        $superAdmin = $this->staff(StaffRole::SuperAdmin);
        Department::create(['name' => 'Operations', 'code' => 'OPS']);

        foreach ([null, 'forged-token'] as $token) {
            $payload = ['name' => 'Operations', 'code' => $token === null ? 'OPS2' : 'OPS3'];
            if ($token !== null) $payload['duplicate_name_confirmation_token'] = $token;

            $this->actingAs($superAdmin)->post(route('departments.store'), $payload)
                ->assertRedirect(route('departments.index'))
                ->assertSessionHas('confirm_duplicate_department_name', true);
        }

        $this->assertSame(2, Department::count());
        $this->assertDatabaseMissing('departments', ['code' => 'OPS2']);
        $this->assertDatabaseMissing('departments', ['code' => 'OPS3']);
    }

    public function test_super_admin_can_edit_a_department_and_keep_its_status(): void
    {
        $superAdmin = $this->staff(StaffRole::SuperAdmin);
        $department = Department::create(['name' => 'Marketing', 'code' => 'MKT', 'is_active' => false]);

        $this->actingAs($superAdmin)->get(route('departments.edit', $department))->assertOk()->assertSee('Edit department');
        $this->actingAs($superAdmin)->put(route('departments.update', $department), ['name' => 'Customer Relations West', 'code' => 'crw'])
            ->assertRedirect(route('departments.index'));

        $this->assertDatabaseHas('departments', ['id' => $department->id, 'name' => 'Customer Relations West', 'code' => 'CRW', 'is_active' => false]);
        $event = SystemHistoryEvent::query()->where('event_type', 'department.updated')->firstOrFail();
        $this->assertSame(['name', 'code'], $event->details['changed_fields']);
        $this->assertSame('Marketing', $event->details['before']['name']);
        $this->assertSame('Customer Relations West', $event->details['after']['name']);
        $this->assertSame('Marketing', $event->details['before']['name']);
        $this->assertSame('Customer Relations West', $event->department_snapshot['name']);
    }

    public function test_deactivation_preserves_staff_assignments_and_existing_assignment_can_still_be_saved(): void
    {
        $superAdmin = $this->staff(StaffRole::SuperAdmin);
        $department = Department::create(['name' => 'Operations', 'code' => 'OPS']);
        $departmentStaff = $this->staff(StaffRole::DepartmentStaff, ['department_id' => $department->id]);

        $this->actingAs($superAdmin)->patch(route('departments.activation', $department))->assertRedirect(route('departments.index'));
        $this->assertDatabaseHas('departments', ['id' => $department->id, 'is_active' => false]);
        $this->assertDatabaseHas('system_history_events', ['event_type' => 'department.deactivated', 'department_id' => $department->id]);
        $this->assertDatabaseHas('users', ['id' => $departmentStaff->id, 'department_id' => $department->id]);

        $this->actingAs($superAdmin)->put(route('staff.update', $departmentStaff), [
            'employee_id' => $departmentStaff->employee_id,
            'name' => 'Updated Department Staff',
            'username' => $departmentStaff->username,
            'email' => $departmentStaff->email,
            'role' => StaffRole::DepartmentStaff->value,
            'department_id' => $department->id,
        ])->assertRedirect();

        $this->assertDatabaseHas('users', ['id' => $departmentStaff->id, 'department_id' => $department->id]);
    }

    public function test_inactive_department_cannot_be_assigned_to_new_staff(): void
    {
        $superAdmin = $this->staff(StaffRole::SuperAdmin);
        $department = Department::create(['name' => 'Audit', 'code' => 'AUD', 'is_active' => false]);

        $this->actingAs($superAdmin)->post(route('staff.store'), [
            'employee_id' => 'INACTIVE-'.str()->uuid(),
            'name' => 'New Staff',
            'username' => 'inactive-'.str()->uuid(),
            'email' => 'inactive-'.str()->uuid().'@example.test',
            'password' => 'a-long-test-password',
            'role' => StaffRole::DepartmentStaff->value,
            'department_id' => $department->id,
        ])->assertRedirect()->assertSessionHasErrors(['department_id' => 'New staff assignments require an active department.']);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_database_restricts_deleting_a_department_referenced_by_staff(): void
    {
        $department = Department::customerRelations();
        $this->staff(StaffRole::DepartmentStaff, ['department_id' => $department->id]);

        try {
            $department->delete();
            $this->fail('A department referenced by staff should not be deleted.');
        } catch (QueryException) {
            $this->assertDatabaseHas('departments', ['id' => $department->id]);
        }
    }

    public function test_only_super_admin_can_manage_departments_and_department_records_cannot_be_deleted(): void
    {
        $department = Department::create(['name' => 'Treasury', 'code' => 'TRS']);
        $superAdmin = $this->staff(StaffRole::SuperAdmin);

        foreach ([StaffRole::Admin, StaffRole::Cr, StaffRole::DepartmentStaff] as $role) {
            $user = $this->staff($role, $role === StaffRole::DepartmentStaff ? ['department_id' => $department->id] : []);
            $this->actingAs($user)->get(route('departments.index'))->assertForbidden();
            $this->actingAs($user)->post(route('departments.store'), ['name' => 'Unauthorized', 'code' => 'NOPE'])->assertForbidden();
            $this->actingAs($user)->patch(route('departments.activation', $department))->assertForbidden();
        }

        $this->actingAs($superAdmin)->delete('/departments/'.$department->id)->assertStatus(405);
        $this->assertDatabaseHas('departments', ['id' => $department->id, 'code' => 'TRS']);
    }

    public function test_search_and_status_filters_use_department_records(): void
    {
        $superAdmin = $this->staff(StaffRole::SuperAdmin);
        Department::create(['name' => 'Accounting', 'code' => 'ACC']);
        Department::create(['name' => 'Audit', 'code' => 'AUD', 'is_active' => false]);

        $this->actingAs($superAdmin)->get(route('departments.index', ['search' => 'AUD', 'status' => 'inactive']))
            ->assertOk()->assertSee('Audit')->assertDontSee('Accounting');

        $this->assertSame(3, Department::count());
    }

    private function staff(StaffRole $role, array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'role' => $role,
            'department_id' => $role === StaffRole::Admin ? Department::customerRelations()->id : null,
            'password' => 'department-test-password',
        ], $attributes));
    }

    private function promptForDuplicateNameConfirmation(User $superAdmin, string $name, string $code): string
    {
        $this->actingAs($superAdmin)->from(route('departments.index'))
            ->post(route('departments.store'), ['name' => $name, 'code' => $code])
            ->assertRedirect(route('departments.index'))
            ->assertSessionHas('confirm_duplicate_department_name', true);

        $token = session('duplicate_department_confirmation_token');
        $this->assertIsString($token);

        $this->actingAs($superAdmin)->get(route('departments.index'))
            ->assertOk()
            ->assertSee('Department Name Already Exists')
            ->assertSee('Proceed Anyway')
            ->assertSee('data-duplicate-name-cancel', false);

        return $token;
    }
}
