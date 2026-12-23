<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Enums\TicketCrPermission;
use App\Enums\TicketPermissionScope;
use App\Models\CustomerRelationsPermissionGrant;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketCrPermissionGrant;
use App\Models\TicketCrPermissionGrantEvent;
use App\Models\User;
use App\Services\TicketAuthorization;
use App\Services\TicketCrGrantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class TicketCrPermissionGrantTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    public function test_super_admin_can_issue_and_revoke_ticket_permissions_across_departments(): void
    {
        $department = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $ticket = Ticket::factory()->create(['assigned_department_id' => $department->id]);
        $recipient = $this->staff(StaffRole::Cr);
        $superAdmin = $this->staff(StaffRole::SuperAdmin);
        $grants = app(TicketCrGrantService::class)->issue($superAdmin, $ticket, $recipient, [TicketCrPermission::Review, TicketCrPermission::Priority], now()->addDay(), 'Approved ticket review.');
        $this->assertCount(2, $grants);
        $this->assertTrue(app(TicketAuthorization::class)->canPerformCrAction($recipient, $ticket, TicketCrPermission::Review));
        app(TicketCrGrantService::class)->revoke($superAdmin, $grants[0], 'Review ended.');
        $this->assertFalse(app(TicketAuthorization::class)->canPerformCrAction($recipient, $ticket, TicketCrPermission::Review));
        $this->assertTrue(app(TicketAuthorization::class)->canPerformCrAction($recipient, $ticket, TicketCrPermission::Priority));
        $this->assertSame(['issued', 'issued', 'revoked'], TicketCrPermissionGrantEvent::query()->orderBy('id')->pluck('event_type')->all());
    }

    public function test_admin_scope_uses_current_assigned_department_and_denies_unassigned_or_other_department_tickets(): void
    {
        $loans = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $finance = Department::create(['name' => 'Finance', 'code' => 'FIN']);
        $admin = $this->staff(StaffRole::Admin, $loans);
        $recipient = $this->staff(StaffRole::Cr);
        $inside = Ticket::factory()->create(['assigned_department_id' => $loans->id]);
        $outside = Ticket::factory()->create(['assigned_department_id' => $finance->id]);
        $unassigned = Ticket::factory()->create(['assigned_department_id' => null]);
        $this->assertTrue($admin->can('manageCrGrants', $inside));
        $this->assertFalse($admin->can('manageCrGrants', $outside));
        $this->assertFalse($admin->can('manageCrGrants', $unassigned));
        $grant = app(TicketCrGrantService::class)->issue($admin, $inside, $recipient, [TicketCrPermission::Review], null, null)[0];
        app(TicketCrGrantService::class)->revoke($admin, $grant, 'Review no longer needed.');
        $this->assertSame(403, $this->from('/')->actingAs($admin)->get(route('tickets.cr-grants.index', $outside))->getStatusCode());
    }

    public function test_cr_review_queue_scope_does_not_grant_ticket_visibility_without_specific_review_permission(): void
    {
        $department = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $ticket = Ticket::factory()->create(['assigned_department_id' => $department->id]);
        $cr = $this->staff(StaffRole::Cr);
        $admin = $this->staff(StaffRole::Admin, Department::customerRelations());
        CustomerRelationsPermissionGrant::create(['user_id' => $cr->id, 'department_id' => Department::customerRelations()->id, 'scope' => TicketPermissionScope::ReviewQueue->value, 'granted_by' => $admin->id, 'grant_reason' => 'Approved CR review queue access.', 'granted_at' => now(), 'status' => 'active']);
        $authorization = app(TicketAuthorization::class);
        $this->assertFalse($authorization->canView($cr, $ticket));
        $this->assertFalse($authorization->visibleTicketsQuery($cr)->whereKey($ticket->id)->exists());
        $grant = TicketCrPermissionGrant::create(['ticket_id' => $ticket->id, 'recipient_user_id' => $cr->id, 'permission' => TicketCrPermission::Review->value, 'issued_by_user_id' => $admin->id, 'issued_at' => now()]);
        $this->assertTrue($authorization->canView($cr, $ticket));
        $this->assertTrue($authorization->visibleTicketsQuery($cr)->whereKey($ticket->id)->exists());
        foreach (['lifecycle', 'assignment', 'followUp', 'priority'] as $ability) {
            $this->assertFalse(Gate::forUser($cr)->allows($ability, $ticket));
        }
        $grant->update(['expires_at' => now()->subSecond()]);
        $this->assertFalse($authorization->canView($cr, $ticket));
    }

    public function test_each_ticket_permission_is_independent_and_inactive_or_ineligible_accounts_cannot_use_it(): void
    {
        $ticket = Ticket::factory()->create();
        $cr = $this->staff(StaffRole::Cr);
        $admin = $this->staff(StaffRole::SuperAdmin);
        $abilityPermissions = [
            'lifecycle' => TicketCrPermission::Lifecycle,
            'assignment' => TicketCrPermission::Assignment,
            'priority' => TicketCrPermission::Priority,
        ];
        foreach ($abilityPermissions as $ability => $permission) {
            $grant = app(TicketCrGrantService::class)->issue($admin, $ticket, $cr, [$permission], null, null)[0];
            foreach ($abilityPermissions as $candidateAbility => $candidatePermission) {
                $this->assertSame($candidateAbility === $ability, Gate::forUser($cr)->allows($candidateAbility, $ticket));
            }
            app(TicketCrGrantService::class)->revoke($admin, $grant, 'Independent permission test complete.');
        }
        $cr->is_active = false;
        $this->assertFalse(app(TicketAuthorization::class)->canPerformCrAction($cr, $ticket, TicketCrPermission::Review));
    }

    public function test_duplicate_active_permission_is_rejected_and_full_revoke_invalidates_each_permission(): void
    {
        $ticket = Ticket::factory()->create();
        $recipient = $this->staff(StaffRole::Cr);
        $admin = $this->staff(StaffRole::SuperAdmin);
        $grants = app(TicketCrGrantService::class)->issue($admin, $ticket, $recipient, [TicketCrPermission::Review, TicketCrPermission::Priority], null, null);
        try {
            app(TicketCrGrantService::class)->issue($admin, $ticket, $recipient, [TicketCrPermission::Review], null, null);
            $this->fail('Duplicate active permissions must be rejected.');
        } catch (HttpException) {
            $this->assertSame(2, TicketCrPermissionGrant::query()->count());
        }
        app(TicketCrGrantService::class)->revokeAll($admin, $ticket, $recipient, 'Authorization ended.');
        foreach ([TicketCrPermission::Review, TicketCrPermission::Priority] as $permission) {
            $this->assertFalse(app(TicketAuthorization::class)->canPerformCrAction($recipient, $ticket, $permission));
        }
    }

    public function test_staff_and_cr_users_cannot_administer_grants_and_only_active_cr_is_eligible(): void
    {
        $ticket = Ticket::factory()->create(['assigned_department_id' => Department::customerRelations()->id]);
        $departmentStaff = $this->staff(StaffRole::DepartmentStaff, Department::customerRelations());
        $cr = $this->staff(StaffRole::Cr);
        $inactiveAdmin = $this->staff(StaffRole::Admin, Department::customerRelations());
        $inactiveAdmin->is_active = false;
        $inactiveAdmin->save();
        $inactiveRecipient = $this->staff(StaffRole::Cr);
        $inactiveRecipient->is_active = false;
        $inactiveRecipient->save();
        $this->assertFalse($departmentStaff->can('manageCrGrants', $ticket));
        $this->assertFalse($cr->can('manageCrGrants', $ticket));
        $this->assertFalse($inactiveAdmin->can('manageCrGrants', $ticket));
        try {
            app(TicketCrGrantService::class)->issue($this->staff(StaffRole::SuperAdmin), $ticket, $departmentStaff, [TicketCrPermission::Review], null, null);
            $this->fail('Department staff cannot receive ticket-specific CR permissions.');
        } catch (HttpException) {
            $this->assertSame(0, TicketCrPermissionGrant::query()->count());
        }
        try {
            app(TicketCrGrantService::class)->issue($this->staff(StaffRole::SuperAdmin), $ticket, $inactiveRecipient, [TicketCrPermission::Review], null, null);
            $this->fail('Inactive CR staff cannot receive ticket-specific permissions.');
        } catch (HttpException) {
            $this->assertSame(0, TicketCrPermissionGrant::query()->count());
        }
        try {
            app(TicketCrGrantService::class)->issue($inactiveAdmin, $ticket, $cr, [TicketCrPermission::Review], null, null);
            $this->fail('Inactive issuers cannot issue permissions.');
        } catch (HttpException) {
            $this->assertSame(0, TicketCrPermissionGrant::query()->count());
        }
    }

    private function staff(StaffRole $role, ?Department $department = null): User
    {
        $index = ++$this->sequence;
        $department ??= Department::customerRelations();

        return User::factory()->create(['employee_id' => 'CR-GRANT-'.$index, 'username' => 'crgrant'.$index, 'email' => 'crgrant'.$index.'@example.test', 'role' => $role, 'department_id' => $role === StaffRole::SuperAdmin ? null : $department?->id, 'is_active' => true]);
    }
}
