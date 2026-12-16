<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\Department;
use App\Models\StaffGovernanceAudit;
use App\Models\StaffGovernanceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use App\Services\SystemHistoryWriter;
use Tests\TestCase;

class SuperAdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_sees_database_backed_dashboard_and_recent_system_history_activity(): void
    {
        $superAdmin = $this->staff(StaffRole::SuperAdmin, ['name' => 'Dashboard Super Admin']);
        $admin = $this->staff(StaffRole::Admin, ['name' => 'Dashboard Admin']);
        $inactiveStaff = $this->staff(StaffRole::Cr, ['name' => 'Inactive Dashboard Staff', 'is_active' => false]);
        $departmentStaff = $this->staff(StaffRole::DepartmentStaff, [
            'name' => 'Department Dashboard Staff',
            'department_id' => Department::create(['name' => 'Loans', 'code' => 'LOANS'])->id,
        ]);
        Department::create(['name' => 'Operations', 'code' => 'OPS', 'is_active' => false]);

        StaffGovernanceRequest::create([
            'target_user_id' => $departmentStaff->id,
            'requester_id' => $admin->id,
            'type' => 'admin_promotion',
            'reason' => 'Nomination submitted for governance review.',
            'status' => 'pending',
        ]);
        DB::transaction(fn () => StaffGovernanceAudit::record(
            $admin, $departmentStaff, 'staff.created', null,
            ['role' => StaffRole::DepartmentStaff->value, 'is_active' => true],
        ));

        $response = $this->actingAs($superAdmin)->get(route('dashboard'));

        $response->assertOk()
            ->assertSeeTextInOrder([
                'Total staff accounts', '4',
                'Active staff', '3',
                'Inactive staff', '1',
                'Departments', '3',
            ])
            ->assertSee('Created a staff account')
            ->assertSee('Dashboard Admin')
            ->assertSee('Department Dashboard Staff')
            ->assertSee('Pending Events')
            ->assertSee('Operational events will appear here after customer intake is implemented.')
            ->assertDontSee('Admin Promotion')
            ->assertSee(route('pending-events.index'))
            ->assertSee(route('staff.index'))
            ->assertSee(route('governance-requests.index'))
            ->assertDontSee($superAdmin->password);
    }

    public function test_dashboard_routes_each_active_role_to_its_own_workspace(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get('/')->assertRedirect(route('login'));

        $department = Department::create(['name' => 'Support', 'code' => 'SUPPORT']);

        foreach ([
            [StaffRole::Admin, []],
            [StaffRole::Cr, []],
            [StaffRole::DepartmentStaff, ['department_id' => $department->id]],
        ] as [$role, $attributes]) {
            $user = $this->staff($role, $attributes);
            $response = $this->actingAs($user)->get(route('dashboard'))->assertOk();
            if ($role === StaffRole::Admin) $response->assertSee('Admin dashboard')->assertSee('Departments');
            if ($role === StaffRole::Cr) $response->assertSee('Customer Relations workspace')->assertSee('Review queue');
            if ($role === StaffRole::DepartmentStaff) $response->assertSee('Support')->assertSee('Department workspace');
        }

        $inactiveSuperAdmin = $this->staff(StaffRole::SuperAdmin, ['is_active' => false]);
        $this->actingAs($inactiveSuperAdmin)->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_dashboard_limits_recent_operational_activity_and_does_not_treat_governance_as_pending_events(): void
    {
        $super = $this->staff(StaffRole::SuperAdmin);
        $admin = $this->staff(StaffRole::Admin);
        $target = $this->staff(StaffRole::Cr, ['name' => 'Event Target']);
        foreach (range(1, 6) as $index) {
            $department = Department::create(['name' => 'Activity Department '.$index, 'code' => 'ACT'.$index]);
            DB::transaction(fn () => app(SystemHistoryWriter::class)->record(
                'department.created', $admin, department: $department, source: $department,
            ));
        }
        $pending = StaffGovernanceRequest::create([
            'target_user_id' => $target->id, 'requester_id' => $admin->id, 'type' => 'admin_promotion',
            'reason' => 'A promotion request for dashboard review.', 'status' => 'pending',
        ]);

        $response = $this->actingAs($super)->get(route('dashboard'))->assertOk()
            ->assertSee('Pending Events')->assertDontSee('Pending Events 0')
            ->assertSee('Operational events will appear here after customer intake is implemented.')
            ->assertDontSee('Event Target')
            ->assertDontSee('Approve')->assertDontSee('Reject');
        $response->assertSee('Activity Department 6')->assertDontSee('Activity Department 1');
        $this->assertDatabaseHas('staff_governance_requests', ['id' => $pending->id, 'status' => 'pending']);
    }

    public function test_super_admin_login_and_root_route_open_the_dashboard(): void
    {
        $superAdmin = $this->staff(StaffRole::SuperAdmin);

        $this->withSession(['url.intended' => '/'])
            ->post(route('login.store'), [
                'identifier' => $superAdmin->username,
                'password' => 'dashboard-password',
            ])
            ->assertRedirect(route('dashboard'));

        $this->get('/')->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_admin_dashboard_resolves_after_stale_super_admin_intended_url(): void
    {
        $admin = $this->staff(StaffRole::Admin);

        $this->withSession(['url.intended' => route('dashboard')])
            ->post(route('login.store'), [
                'identifier' => $admin->username,
                'password' => 'dashboard-password',
            ])
            ->assertRedirect(route('dashboard'));

        $this->get(route('dashboard'))->assertOk()->assertSee('Admin dashboard');
    }

    public function test_login_discards_a_stale_unauthorized_destination_and_switches_account_context(): void
    {
        $department = Department::create(['name' => 'Support', 'code' => 'SUPPORT']);
        $firstAccount = $this->staff(StaffRole::DepartmentStaff, ['department_id' => $department->id]);
        $superAdmin = $this->staff(StaffRole::SuperAdmin);

        $this->actingAs($firstAccount)->get(route('departments.index'))->assertForbidden();
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->withSession(['url.intended' => route('departments.index')])
            ->post(route('login.store'), ['identifier' => $superAdmin->username, 'password' => 'dashboard-password'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($superAdmin);
        $this->assertNull(session('url.intended'));
        $this->get(route('dashboard'))->assertOk()->assertSee('Super Admin');
    }

    public function test_customer_relations_workspace_pages_are_real_routes_and_department_staff_are_denied(): void
    {
        $cr = $this->staff(StaffRole::Cr);
        foreach (['cr.dashboard', 'cr.review-queue', 'cr.completion-reviews', 'cr.resolution-reports', 'cr.review-history', 'cr.customer-communication', 'cr.department-events'] as $routeName) {
            $this->actingAs($cr)->get(route($routeName))->assertOk();
        }

        $departmentStaff = $this->staff(StaffRole::DepartmentStaff, ['department_id' => $cr->department_id]);
        $this->actingAs($departmentStaff)->get(route('cr.review-queue'))->assertForbidden();
        $this->actingAs($departmentStaff)->get(route('dashboard'))->assertOk()->assertDontSee('Review queue');
    }

    public function test_staff_management_route_remains_available_to_super_admin(): void
    {
        $superAdmin = $this->staff(StaffRole::SuperAdmin);

        $this->actingAs($superAdmin)
            ->get(route('staff.index'))
            ->assertOk()
            ->assertSee('Staff directory');
    }

    private function staff(StaffRole $role, array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'role' => $role,
            'department_id' => $role === StaffRole::Admin ? Department::customerRelations()->id : null,
            'password' => 'dashboard-password',
        ], $attributes));
    }
}
