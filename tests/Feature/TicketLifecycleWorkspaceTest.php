<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Enums\TicketCrPermission;
use App\Enums\TicketEventType;
use App\Enums\TicketPermissionScope;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\CustomerRelationsPermissionGrant;
use App\Models\Department;
use App\Models\ResolutionReport;
use App\Models\ResolutionVerification;
use App\Models\Ticket;
use App\Models\TicketAccessToken;
use App\Models\TicketEvent;
use App\Models\User;
use App\Services\TicketAccessService;
use App\Services\TicketAssignmentService;
use App\Services\TicketCrGrantService;
use App\Services\TicketFollowUpService;
use App\Services\TicketLifecycleService;
use App\Services\TicketPriorityService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TicketLifecycleWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    public function test_workspace_list_and_detail_are_limited_to_assigned_department_for_department_staff(): void
    {
        $loans = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $finance = Department::create(['name' => 'Finance', 'code' => 'FIN']);
        $staff = $this->staff(StaffRole::DepartmentStaff, $loans);
        $visible = Ticket::factory()->create(['customer_selected_department_id' => $finance->id, 'assigned_department_id' => $loans->id]);
        $hidden = Ticket::factory()->create(['customer_selected_department_id' => $loans->id, 'assigned_department_id' => $finance->id]);
        $unassigned = Ticket::factory()->create(['customer_selected_department_id' => $loans->id, 'assigned_department_id' => null]);
        $this->actingAs($staff)->get(route('tickets.index'))->assertOk()->assertSee($visible->public_reference)->assertDontSee($hidden->public_reference)->assertDontSee($unassigned->public_reference);
        $this->get(route('tickets.show', $hidden))->assertNotFound();
        $this->get(route('tickets.show', $visible))->assertOk();
    }

    public function test_cr_ticket_workspace_requires_both_queue_scope_and_specific_review_grant(): void
    {
        $department = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $ticket = Ticket::factory()->create(['assigned_department_id' => $department->id]);
        $cr = $this->staff(StaffRole::Cr);
        $admin = $this->staff(StaffRole::SuperAdmin);
        $this->actingAs($cr)->get(route('tickets.index'))->assertForbidden();
        $this->grantQueue($cr, $admin);
        $this->get(route('tickets.index'))->assertOk()->assertDontSee($ticket->public_reference);
        app(TicketCrGrantService::class)->issue($admin, $ticket, $cr, [TicketCrPermission::Review], null, null);
        $this->get(route('tickets.index'))->assertSee($ticket->public_reference);
        $this->get(route('tickets.show', $ticket))->assertOk();
    }

    public function test_lifecycle_transitions_reopen_and_append_events_atomically(): void
    {
        $department = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $staff = $this->staff(StaffRole::DepartmentStaff, $department);
        $ticket = Ticket::factory()->create(['assigned_department_id' => $department->id]);
        $ticket = app(TicketLifecycleService::class)->transition($staff, $ticket, TicketStatus::Open);
        $ticket = app(TicketLifecycleService::class)->transition($staff, $ticket, TicketStatus::InProgress);
        $ticket = app(TicketLifecycleService::class)->transition($staff, $ticket, TicketStatus::AwaitingCustomer);
        $report = ResolutionReport::factory()->create(['ticket_id' => $ticket->id, 'submitted_by_user_id' => $staff->id]);
        ResolutionVerification::factory()->create([
            'resolution_report_id' => $report->id,
            'report_version_number' => $report->version_number,
            'verifier_user_id' => $staff->id,
        ]);
        $ticket = app(TicketLifecycleService::class)->transition($staff, $ticket, TicketStatus::Resolved);
        $this->assertNotNull($ticket->resolved_at);
        $ticket = app(TicketLifecycleService::class)->transition($staff, $ticket, TicketStatus::Closed);
        $ticket = app(TicketLifecycleService::class)->transition($staff, $ticket, TicketStatus::Open);
        $this->assertNull($ticket->resolved_at);
        $this->assertNull($ticket->closed_at);
        $this->assertDatabaseHas('ticket_events', ['ticket_id' => $ticket->id, 'event_type' => TicketEventType::TicketReopened->value]);
    }

    public function test_lifecycle_rejects_skipped_transition_and_event_failure_rolls_back_status(): void
    {
        $department = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $staff = $this->staff(StaffRole::DepartmentStaff, $department);
        $ticket = Ticket::factory()->create(['assigned_department_id' => $department->id]);
        try {
            app(TicketLifecycleService::class)->transition($staff, $ticket, TicketStatus::Resolved);
            $this->fail('Skipped lifecycle transitions must be rejected.');
        } catch (ValidationException) {
            $this->assertSame(TicketStatus::Submitted, $ticket->fresh()->status);
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE FUNCTION reject_ticket_status_event() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    RAISE EXCEPTION 'test failure';
                END;
                $$
                SQL);
            DB::unprepared("CREATE TRIGGER reject_ticket_status_event BEFORE INSERT ON ticket_events FOR EACH ROW WHEN (NEW.event_type = 'status_changed') EXECUTE FUNCTION reject_ticket_status_event()");
        } else {
            DB::statement("CREATE TRIGGER reject_ticket_status_event BEFORE INSERT ON ticket_events WHEN NEW.event_type = 'status_changed' BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        }
        try {
            app(TicketLifecycleService::class)->transition($staff, $ticket, TicketStatus::Open);
            $this->fail('Injected event failure must abort the status update.');
        } catch (QueryException) {
            $this->assertSame(TicketStatus::Submitted, $ticket->fresh()->status);
            $this->assertSame(0, TicketEvent::query()->where('ticket_id', $ticket->id)->count());
        }
    }

    public function test_assignment_validates_department_and_staff_and_preserves_selected_department_snapshot(): void
    {
        $selected = Department::create(['name' => 'Selected', 'code' => 'SEL']);
        $assigned = Department::create(['name' => 'Assigned', 'code' => 'ASG']);
        $other = Department::create(['name' => 'Other', 'code' => 'OTH']);
        $admin = $this->staff(StaffRole::Admin);
        $valid = $this->staff(StaffRole::DepartmentStaff, $assigned);
        $wrongDepartment = $this->staff(StaffRole::DepartmentStaff, $other);
        $ticket = Ticket::factory()->create(['customer_selected_department_id' => $selected->id, 'customer_selected_department_name' => 'Customer snapshot', 'customer_selected_department_code' => 'SNAP']);
        try {
            app(TicketAssignmentService::class)->assign($admin, $ticket, $assigned->id, $wrongDepartment->id);
            $this->fail('An assignee from another department must be rejected.');
        } catch (ValidationException) {
            $this->assertNull($ticket->fresh()->assigned_department_id);
        }
        $ticket = app(TicketAssignmentService::class)->assign($admin, $ticket, $assigned->id, $valid->id);
        $this->assertSame($assigned->id, $ticket->assigned_department_id);
        $this->assertSame($valid->id, $ticket->assigned_staff_id);
        $this->assertSame('Customer snapshot', $ticket->customer_selected_department_name);
        $ticket = app(TicketAssignmentService::class)->assign($admin, $ticket, null, null);
        $this->assertNull($ticket->assigned_department_id);
        $this->assertNull($ticket->assigned_staff_id);
        $this->assertDatabaseHas('ticket_events', ['ticket_id' => $ticket->id, 'event_type' => TicketEventType::AssignmentChanged->value]);
        $this->assertDatabaseHas('ticket_events', ['ticket_id' => $ticket->id, 'event_type' => TicketEventType::DepartmentChanged->value]);
    }

    public function test_cr_lifecycle_assignment_and_priority_permissions_are_independent(): void
    {
        $department = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $cr = $this->staff(StaffRole::Cr);
        $admin = $this->staff(StaffRole::SuperAdmin);
        $ticket = Ticket::factory()->create(['assigned_department_id' => $department->id]);
        app(TicketCrGrantService::class)->issue($admin, $ticket, $cr, [TicketCrPermission::Review], null, null);
        $this->assertFalse($cr->can('lifecycle', $ticket));
        $this->assertFalse($cr->can('assignment', $ticket));
        $this->assertFalse($cr->can('priority', $ticket));
        $lifecycleGrant = app(TicketCrGrantService::class)->issue($admin, $ticket, $cr, [TicketCrPermission::Lifecycle], null, null)[0];
        app(TicketLifecycleService::class)->transition($cr, $ticket, TicketStatus::Open);
        $this->assertSame(TicketStatus::Open, $ticket->fresh()->status);
        app(TicketCrGrantService::class)->revoke($admin, $lifecycleGrant, null);
        $assignmentGrant = app(TicketCrGrantService::class)->issue($admin, $ticket, $cr, [TicketCrPermission::Assignment], null, null)[0];
        $assignee = $this->staff(StaffRole::DepartmentStaff, $department);
        app(TicketAssignmentService::class)->assign($cr, $ticket, $department->id, $assignee->id);
        $this->assertSame($assignee->id, $ticket->fresh()->assigned_staff_id);
        app(TicketCrGrantService::class)->revoke($admin, $assignmentGrant, null);
        app(TicketCrGrantService::class)->issue($admin, $ticket, $cr, [TicketCrPermission::Priority], null, null);
        app(TicketPriorityService::class)->change($cr, $ticket, TicketPriority::High);
        $this->assertSame(TicketPriority::High, $ticket->fresh()->priority);
    }

    public function test_follow_up_requires_original_customer_access_and_creates_independent_critical_ticket(): void
    {
        $department = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $previous = Ticket::factory()->create([
            'customer_selected_department_id' => $department->id, 'customer_selected_department_name' => 'Loans', 'customer_selected_department_code' => 'LOANS',
            'status' => TicketStatus::Resolved, 'resolved_at' => now(), 'customer_email' => 'person@example.test',
        ]);
        $token = app(TicketAccessService::class)->issue($previous);
        $this->get(route('ticket.access.confirm', $token))->assertOk();
        $this->post(route('ticket.access.confirm.store', $token))->assertRedirect(route('customer-tickets.show', $previous->public_reference));
        $this->get(route('customer-tickets.follow-ups.create', $previous->public_reference))->assertOk()->assertSee('person@example.test');
        $response = $this->post(route('customer-tickets.follow-ups.store', $previous->public_reference), [
            'customer_name' => 'Edited Contact', 'customer_email' => 'new@example.test', 'subject' => 'Still broken',
            'customer_description' => 'New details about the unresolved issue.', 'category' => 'complaint', 'privacy_acknowledged' => 'yes', 'follow_up_is_unresolved' => '1', 'priority' => 'low',
        ])->assertOk()->assertSee('Follow-up received');
        $followUp = Ticket::query()->where('follow_up_of_ticket_id', $previous->id)->firstOrFail();
        $this->assertSame(TicketPriority::Critical, $followUp->priority);
        $this->assertSame('person@example.test', $previous->fresh()->customer_email);
        $this->assertSame('new@example.test', $followUp->customer_email);
        $this->assertTrue(TicketAccessToken::query()->where('ticket_id', $followUp->id)->exists());
        $this->assertNotSame($previous->id, $followUp->id);
        $this->assertDatabaseHas('ticket_events', ['ticket_id' => $followUp->id, 'event_type' => TicketEventType::FollowUpCreated->value]);
        $this->assertStringContainsString($followUp->public_reference, $response->getContent());
        $this->get(route('customer-tickets.index'))->assertDontSee($followUp->public_reference);
        $this->get(route('customer-tickets.show', $followUp->public_reference))->assertNotFound();
    }

    public function test_follow_up_of_closed_ticket_requires_yes_no_and_no_uses_normal_priority(): void
    {
        $department = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $staff = $this->staff(StaffRole::DepartmentStaff, $department);
        $ticket = Ticket::factory()->create(['assigned_department_id' => $department->id, 'status' => TicketStatus::Closed, 'closed_at' => now()]);
        $payload = ['customer_name' => 'Customer', 'customer_email' => 'c@example.test', 'subject' => 'Follow-up', 'customer_description' => 'Details', 'category' => 'concern', 'priority' => 'critical'];
        $this->actingAs($staff)->post(route('tickets.follow-ups.store', $ticket), $payload)->assertSessionHasErrors('follow_up_is_unresolved');
        $this->post(route('tickets.follow-ups.store', $ticket), $payload + ['follow_up_is_unresolved' => '0'])->assertRedirect(route('tickets.show', $ticket));
        $new = Ticket::query()->where('follow_up_of_ticket_id', $ticket->id)->firstOrFail();
        $this->assertSame(TicketPriority::Normal, $new->priority);
        $this->assertFalse($new->follow_up_is_unresolved);
        $this->assertSame(TicketStatus::Closed, $ticket->fresh()->status);
    }

    public function test_cr_follow_up_requires_follow_up_grant_in_addition_to_ticket_visibility(): void
    {
        $department = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $cr = $this->staff(StaffRole::Cr);
        $admin = $this->staff(StaffRole::SuperAdmin);
        $ticket = Ticket::factory()->create(['assigned_department_id' => $department->id]);
        $this->grantQueue($cr, $admin);
        app(TicketCrGrantService::class)->issue($admin, $ticket, $cr, [TicketCrPermission::Review], null, null);
        $payload = ['customer_name' => 'Customer', 'customer_email' => 'c@example.test', 'subject' => 'Follow-up', 'customer_description' => 'Details', 'category' => 'concern'];
        $this->actingAs($cr)->post(route('tickets.follow-ups.store', $ticket), $payload)->assertForbidden();
        app(TicketCrGrantService::class)->issue($admin, $ticket, $cr, [TicketCrPermission::FollowUp], null, null);
        $this->post(route('tickets.follow-ups.store', $ticket), $payload)->assertRedirect(route('tickets.show', $ticket));
        $this->assertDatabaseHas('tickets', ['follow_up_of_ticket_id' => $ticket->id, 'encoded_by_user_id' => $cr->id]);
    }

    public function test_follow_ups_can_be_repeated_as_a_chain_without_changing_predecessors(): void
    {
        $department = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $admin = $this->staff(StaffRole::Admin);
        $first = Ticket::factory()->create(['assigned_department_id' => $department->id, 'customer_name' => 'Original Name']);
        $data = ['customer_name' => 'Edited Name', 'customer_email' => 'c@example.test', 'subject' => 'Another follow-up', 'customer_description' => 'New information', 'category' => 'request'];
        $second = app(TicketFollowUpService::class)->createStaff($admin, $first, $data, null);
        $third = app(TicketFollowUpService::class)->createStaff($admin, $second, $data, null);
        $this->assertSame($first->id, $second->follow_up_of_ticket_id);
        $this->assertSame($second->id, $third->follow_up_of_ticket_id);
        $this->assertSame('Original Name', $first->fresh()->customer_name);
        $this->assertSame($first->customer_selected_department_id, $third->customer_selected_department_id);
    }

    public function test_follow_up_relationship_cannot_be_self_referenced_or_rewritten(): void
    {
        $ticket = Ticket::factory()->create();
        try {
            DB::transaction(fn () => DB::table('tickets')->where('id', $ticket->id)->update(['follow_up_of_ticket_id' => $ticket->id]));
            $this->fail('A ticket cannot reference itself as its predecessor.');
        } catch (QueryException) {
            $this->assertNull($ticket->fresh()->follow_up_of_ticket_id);
        }
        $admin = $this->staff(StaffRole::Admin);
        $followUp = app(TicketFollowUpService::class)->createStaff($admin, $ticket, ['customer_name' => 'Customer', 'customer_email' => 'c@example.test', 'subject' => 'Follow-up', 'customer_description' => 'Details', 'category' => 'concern'], null);
        $other = Ticket::factory()->create();
        try {
            DB::transaction(fn () => DB::table('tickets')->where('id', $followUp->id)->update(['follow_up_of_ticket_id' => $other->id]));
            $this->fail('An established follow-up predecessor cannot be rewritten.');
        } catch (QueryException) {
            $this->assertSame($ticket->id, $followUp->fresh()->follow_up_of_ticket_id);
        }
    }

    private function grantQueue(User $recipient, User $issuer): void
    {
        CustomerRelationsPermissionGrant::create(['user_id' => $recipient->id, 'department_id' => Department::customerRelations()->id, 'scope' => TicketPermissionScope::ReviewQueue->value, 'granted_by' => $issuer->id, 'grant_reason' => 'Approved ticket review workspace access.', 'granted_at' => now(), 'status' => 'active']);
    }

    private function staff(StaffRole $role, ?Department $department = null): User
    {
        $number = ++$this->sequence;
        $department ??= Department::customerRelations();

        return User::factory()->create(['employee_id' => 'LIFE-'.$number, 'name' => 'Lifecycle Staff '.$number, 'username' => 'lifecycle'.$number, 'email' => 'lifecycle'.$number.'@example.test', 'role' => $role, 'department_id' => $role === StaffRole::SuperAdmin ? null : $department?->id, 'is_active' => true]);
    }
}
