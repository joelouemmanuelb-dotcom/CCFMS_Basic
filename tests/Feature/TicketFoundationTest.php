<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Enums\TicketActorType;
use App\Enums\TicketEventType;
use App\Enums\TicketIntakeChannel;
use App\Enums\TicketIntakeSource;
use App\Enums\TicketPermissionScope;
use App\Models\CustomerRelationsPermissionGrant;
use App\Models\Department;
use App\Models\SystemHistoryEvent;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Services\SystemHistoryAccess;
use App\Services\SystemHistoryPresenter;
use App\Services\TicketAuditRecorder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

class TicketFoundationTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    public function test_ticket_factory_uses_unique_unpredictable_references_and_hides_customer_data(): void
    {
        $first = Ticket::factory()->create();
        $second = Ticket::factory()->create();

        $this->assertNotSame($first->public_reference, $second->public_reference);
        $this->assertMatchesRegularExpression('/^CCF-[A-F0-9]{32}$/', $first->public_reference);
        $this->assertArrayNotHasKey('customer_name', $first->toArray());
        $this->assertArrayNotHasKey('subject', $first->toArray());
        $this->assertArrayNotHasKey('customer_email', $first->toArray());
        $this->assertArrayNotHasKey('customer_description', $first->toArray());
        $this->assertNotContains('access_token_hash', Schema::getColumnListing('tickets'));
    }

    public function test_model_generates_a_non_guessable_ticket_reference_and_the_database_enforces_uniqueness(): void
    {
        $ticket = Ticket::factory()->make(['public_reference' => null]);
        $ticket->save();

        $this->assertMatchesRegularExpression('/^CCF-[A-F0-9]{32}$/', $ticket->public_reference);

        try {
            DB::transaction(fn () => Ticket::factory()->create(['public_reference' => $ticket->public_reference]));
            $this->fail('The database must reject duplicate ticket references.');
        } catch (QueryException) {
            $this->assertSame(1, Ticket::query()->count());
        }
    }

    public function test_mass_assignment_cannot_change_assignment_or_source_fields(): void
    {
        $ticket = Ticket::factory()->create();
        $ticket->fill([
            'assigned_department_id' => 99,
            'assigned_staff_id' => 99,
            'encoded_by_user_id' => 99,
            'intake_source' => TicketIntakeSource::StaffEncoded,
            'public_reference' => 'CCF-GUESSED',
        ]);

        $this->assertNull($ticket->assigned_department_id);
        $this->assertNull($ticket->assigned_staff_id);
        $this->assertNull($ticket->encoded_by_user_id);
        $this->assertSame(TicketIntakeSource::CustomerSubmitted, $ticket->intake_source);
        $this->assertMatchesRegularExpression('/^CCF-[A-F0-9]{32}$/', $ticket->public_reference);
    }

    public function test_database_check_constraints_reject_unknown_ticket_and_event_enum_values(): void
    {
        $ticket = Ticket::factory()->create();

        foreach (['category' => 'other', 'priority' => 'urgent-ish', 'intake_source' => 'api', 'status' => 'unknown'] as $column => $invalidValue) {
            try {
                DB::transaction(fn () => DB::table('tickets')->where('id', $ticket->id)->update([$column => $invalidValue]));
                $this->fail('The database must reject unsupported ticket '.$column.' values.');
            } catch (QueryException) {
                $this->assertModelExists($ticket);
            }
        }

        try {
            DB::transaction(fn () => DB::table('ticket_events')->insert([
                'ticket_id' => $ticket->id,
                'event_type' => 'unreviewed_mutation',
                'actor_type' => 'customer',
                'occurred_at' => now('UTC'),
                'safe_details' => '{}',
                'created_at' => now('UTC'),
            ]));
            $this->fail('The database must reject unsupported ticket event types.');
        } catch (QueryException) {
            $this->assertSame(0, TicketEvent::query()->count());
        }
    }

    public function test_ticket_foreign_keys_restrict_delete_and_update_on_all_supported_references(): void
    {
        foreach (['tickets', 'ticket_events'] as $table) {
            if (DB::getDriverName() === 'pgsql') {
                $foreignKeys = DB::select(
                    'SELECT referential_constraints.delete_rule AS on_delete, referential_constraints.update_rule AS on_update
                    FROM information_schema.referential_constraints
                    JOIN information_schema.table_constraints USING (constraint_catalog, constraint_schema, constraint_name)
                    WHERE table_constraints.table_schema = current_schema()
                    AND table_constraints.table_name = ?
                    AND table_constraints.constraint_type = ? ',
                    [$table, 'FOREIGN KEY'],
                );
            } else {
                $foreignKeys = DB::select("PRAGMA foreign_key_list($table)");
            }

            $this->assertNotEmpty($foreignKeys);
            foreach ($foreignKeys as $foreignKey) {
                $this->assertSame('RESTRICT', strtoupper($foreignKey->on_delete));
                $this->assertSame('RESTRICT', strtoupper($foreignKey->on_update));
            }
        }
    }

    public function test_ticket_original_submission_and_primary_key_are_immutable_in_the_database(): void
    {
        $ticket = Ticket::factory()->create();

        try {
            DB::transaction(fn () => DB::table('tickets')->where('id', $ticket->id)->update(['id' => $ticket->id + 500]));
            $this->fail('The ticket primary key must be immutable.');
        } catch (QueryException) {
            $this->assertModelExists($ticket);
        }

        try {
            DB::transaction(fn () => DB::table('tickets')->where('id', $ticket->id)->update(['customer_selected_department_id' => Department::query()->where('id', '<>', $ticket->customer_selected_department_id)->value('id')]));
            $this->fail('The original customer-selected department must be immutable.');
        } catch (QueryException) {
            $this->assertSame($ticket->customer_selected_department_id, $ticket->fresh()->customer_selected_department_id);
        }

        $ticket->forceFill(['status' => 'open'])->save();
        $this->assertSame('open', $ticket->fresh()->status->value);
    }

    public function test_ticket_submission_snapshots_are_immutable_while_operational_updates_succeed(): void
    {
        $customerTicket = Ticket::factory()->create(['encoded_by_snapshot' => null]);
        $staff = User::factory()->create(['role' => StaffRole::SuperAdmin, 'department_id' => null]);
        $staffSnapshot = ['id' => $staff->id, 'name' => $staff->name, 'role' => StaffRole::SuperAdmin->value];
        $staffTicket = Ticket::factory()->create([
            'intake_source' => TicketIntakeSource::StaffEncoded,
            'intake_channel' => TicketIntakeChannel::StaffEncoded,
            'encoded_by_user_id' => $staff->id,
            'encoded_by_snapshot' => $staffSnapshot,
        ]);

        $customerTicket->forceFill(['status' => 'open'])->save();
        $staffTicket->forceFill(['status' => 'open'])->save();

        foreach ([
            [$customerTicket, json_encode($staffSnapshot, JSON_THROW_ON_ERROR), null],
            [$staffTicket, null, $staffSnapshot],
            [$staffTicket, json_encode([...$staffSnapshot, 'name' => 'Changed Staff'], JSON_THROW_ON_ERROR), $staffSnapshot],
        ] as [$ticket, $replacementSnapshot, $expectedSnapshot]) {
            try {
                DB::transaction(fn () => DB::table('tickets')->where('id', $ticket->id)->update([
                    'encoded_by_snapshot' => $replacementSnapshot,
                ]));
                $this->fail('The original encoder snapshot must remain immutable.');
            } catch (QueryException) {
                $this->assertSame($expectedSnapshot, $ticket->fresh()->encoded_by_snapshot);
            }
        }

        $this->assertSame('open', $customerTicket->fresh()->status->value);
        $this->assertSame('open', $staffTicket->fresh()->status->value);
    }

    public function test_ticket_events_are_append_only_at_model_and_database_levels(): void
    {
        $ticket = Ticket::factory()->create();
        $event = $ticket->events()->make([
            'event_type' => TicketEventType::CustomerSubmitted,
            'actor_type' => TicketActorType::Customer,
            'department_id' => $ticket->customer_selected_department_id,
            'occurred_at' => now('UTC'),
        ]);
        $event->forceFill(['safe_details' => []])->save();

        try {
            $event->update(['event_type' => TicketEventType::StaffEncoded]);
            $this->fail('Ticket event model updates must be rejected.');
        } catch (LogicException) {
            $this->assertSame(TicketEventType::CustomerSubmitted, $event->fresh()->event_type);
        }

        try {
            DB::transaction(fn () => DB::table('ticket_events')->where('id', $event->id)->update(['event_type' => 'staff_encoded']));
            $this->fail('Ticket event SQL updates must be rejected.');
        } catch (QueryException) {
            $this->assertModelExists($event);
        }

        try {
            DB::transaction(fn () => DB::table('ticket_events')->where('id', $event->id)->delete());
            $this->fail('Ticket event SQL deletes must be rejected.');
        } catch (QueryException) {
            $this->assertModelExists($event);
        }
    }

    public function test_audit_recorder_preserves_customer_origin_and_writes_only_safe_history_summaries(): void
    {
        $ticket = Ticket::factory()->create([
            'customer_name' => 'Private Customer Name',
            'customer_email' => 'private.customer@example.test',
            'customer_phone' => '555-0199',
            'customer_description' => 'Sensitive complaint detail that must not be copied to system history.',
        ]);

        $event = app(TicketAuditRecorder::class)->recordInitialSubmission($ticket);
        $history = SystemHistoryEvent::query()->where('event_domain', 'tickets')->firstOrFail();

        $this->assertSame(TicketEventType::CustomerSubmitted, $event->event_type);
        $this->assertSame(TicketActorType::Customer, $event->actor_type);
        $this->assertNull($event->actor_user_id);
        $this->assertSame('Customer', $history->actor_snapshot['label']);
        $this->assertSame(['ticket_id', 'category', 'priority', 'intake_source'], array_keys($history->details));
        $this->assertSame('ticket_event', $history->source_type);
        $this->assertTrue($ticket->selectedDepartment->customerSelectedTickets()->whereKey($ticket->id)->exists());
        $this->assertStringNotContainsString('Private Customer Name', json_encode($history->toArray()));
        $this->assertStringNotContainsString('private.customer@example.test', json_encode($history->toArray()));
        $this->assertStringNotContainsString('Sensitive complaint detail', json_encode($history->toArray()));
    }

    public function test_staff_encoded_ticket_events_keep_staff_attribution_separate_from_the_customer(): void
    {
        $encoder = $this->staff(StaffRole::DepartmentStaff);
        $ticket = Ticket::factory()->staffEncodedBy($encoder->id)->create();

        $event = app(TicketAuditRecorder::class)->recordInitialSubmission($ticket, $encoder);
        $history = SystemHistoryEvent::query()->where('event_domain', 'tickets')->firstOrFail();

        $this->assertSame(TicketEventType::StaffEncoded, $event->event_type);
        $this->assertSame(TicketActorType::Staff, $event->actor_type);
        $this->assertSame($encoder->id, $event->actor_user_id);
        $this->assertSame($encoder->id, $history->actor_user_id);
        $this->assertTrue($encoder->createdTickets()->whereKey($ticket->id)->exists());
        $this->assertTrue($encoder->ticketEvents()->whereKey($event->id)->exists());
        $this->assertSame('Staff recorded a customer ticket', app(SystemHistoryPresenter::class)->summary($history));
    }

    public function test_audit_recorder_rejects_mismatched_ticket_creation_attribution(): void
    {
        $ticket = Ticket::factory()->create();
        $encoder = $this->staff(StaffRole::DepartmentStaff);

        try {
            app(TicketAuditRecorder::class)->recordInitialSubmission($ticket, $encoder);
            $this->fail('Customer-origin ticket submissions cannot be attributed to a staff encoder.');
        } catch (LogicException) {
            $this->assertSame(0, TicketEvent::query()->count());
        }
    }

    public function test_customer_relations_role_alone_never_grants_ticket_access(): void
    {
        $customerRelations = $this->staff(StaffRole::Cr);
        $ticket = Ticket::factory()->create();

        $this->assertFalse($customerRelations->can('view-ticket-queue'));
        $this->assertFalse($customerRelations->can('view', $ticket));
        $this->assertFalse($customerRelations->can('manage-ticket-relationships'));
    }

    public function test_each_ticket_cr_scope_requires_its_active_nonexpired_and_nonrevoked_grant(): void
    {
        $customerRelations = $this->staff(StaffRole::Cr);
        $admin = $this->staff(StaffRole::Admin, Department::customerRelations());

        $abilities = [
            TicketPermissionScope::ReviewQueue->value => 'view-ticket-queue',
            TicketPermissionScope::IntakeCreate->value => 'create-ticket-intake',
            TicketPermissionScope::AccessLinksManage->value => 'manage-ticket-access-links',
            TicketPermissionScope::InvalidSubmissionsManage->value => 'manage-ticket-invalid-submissions',
            TicketPermissionScope::RelationshipsManage->value => 'manage-ticket-relationships',
        ];

        foreach ($abilities as $scope => $ability) {
            $this->assertFalse(Gate::forUser($customerRelations)->allows($ability));

            CustomerRelationsPermissionGrant::create([
                'user_id' => $customerRelations->id,
                'department_id' => Department::customerRelations()->id,
                'scope' => $scope,
                'granted_by' => $admin->id,
                'grant_reason' => 'Approved temporary ticket scope for the assigned staff member.',
                'granted_at' => now('UTC'),
                'status' => 'active',
                'expires_at' => now('UTC')->addHour(),
            ]);

            $this->assertTrue(Gate::forUser($customerRelations)->allows($ability));
        }

        $expired = CustomerRelationsPermissionGrant::query()->where('scope', TicketPermissionScope::ReviewQueue->value)->firstOrFail();
        $expired->update(['expires_at' => now('UTC')->subSecond()]);
        $this->assertFalse($customerRelations->can('view-ticket-queue'));

        $expired->update(['expires_at' => null, 'revoked_at' => now('UTC')]);
        $this->assertFalse($customerRelations->can('view-ticket-queue'));
    }

    public function test_admin_and_super_admin_have_organization_ticket_oversight_but_department_staff_are_department_scoped(): void
    {
        $loans = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $finance = Department::create(['name' => 'Finance', 'code' => 'FINANCE']);
        $loansStaff = $this->staff(StaffRole::DepartmentStaff, $loans);
        $loansTicket = Ticket::factory()->create([
            'customer_selected_department_id' => $loans->id,
            'customer_selected_department_name' => $loans->name,
            'customer_selected_department_code' => $loans->code,
            'assigned_department_id' => $loans->id,
            'assigned_staff_id' => $loansStaff->id,
        ]);
        $financeTicket = Ticket::factory()->create([
            'customer_selected_department_id' => $finance->id,
            'customer_selected_department_name' => $finance->name,
            'customer_selected_department_code' => $finance->code,
        ]);
        $admin = $this->staff(StaffRole::Admin);
        $superAdmin = $this->staff(StaffRole::SuperAdmin);

        $this->assertTrue($loansStaff->can('view-ticket-queue'));
        $this->assertTrue($loansStaff->can('view', $loansTicket));
        $this->assertTrue($loans->assignedTickets()->whereKey($loansTicket->id)->exists());
        $this->assertTrue($loansStaff->assignedTickets()->whereKey($loansTicket->id)->exists());
        $this->assertFalse($loansStaff->can('view', $financeTicket));
        $this->assertTrue($admin->can('view', $financeTicket));
        $this->assertTrue($superAdmin->can('view', $financeTicket));

        $superAdmin->is_active = false;
        $this->assertFalse($superAdmin->can('view', $financeTicket));
    }

    public function test_cr_ticket_history_grant_adds_only_organization_ticket_domain_history(): void
    {
        $crDepartment = Department::customerRelations();
        $otherDepartment = Department::create(['name' => 'Loans', 'code' => 'LOAN']);
        $admin = $this->staff(StaffRole::Admin, $crDepartment);
        $customerRelations = $this->staff(StaffRole::Cr);
        $grant = CustomerRelationsPermissionGrant::create([
            'user_id' => $customerRelations->id,
            'department_id' => $crDepartment->id,
            'scope' => TicketPermissionScope::ReviewQueue->value,
            'granted_by' => $admin->id,
            'grant_reason' => 'Approved access for organization ticket review history.',
            'granted_at' => now('UTC'),
            'status' => 'active',
        ]);

        $ticketHistory = $this->history('ticket.customer_submitted', 'tickets', $otherDepartment, $customerRelations);
        $otherDepartmentEvent = $this->history('department.created', 'department', $otherDepartment, $admin);
        $otherPermissionEvent = $this->history('permission.granted', 'cr_permissions', $otherDepartment, $admin);
        $localDepartmentEvent = $this->history('department.updated', 'department', $crDepartment, $admin);
        $localPermissionEvent = $this->history('permission.granted', 'cr_permissions', $crDepartment, $admin);

        $query = app(SystemHistoryAccess::class)->queryFor($customerRelations);

        $this->assertTrue((clone $query)->whereKey($ticketHistory->id)->exists());
        $this->assertFalse((clone $query)->whereKey($otherDepartmentEvent->id)->exists());
        $this->assertFalse((clone $query)->whereKey($otherPermissionEvent->id)->exists());
        $this->assertTrue((clone $query)->whereKey($localDepartmentEvent->id)->exists());
        $this->assertTrue((clone $query)->whereKey($localPermissionEvent->id)->exists());

        $this->actingAs($customerRelations)->get(route('system-history.index', ['domain' => 'tickets']))
            ->assertOk()->assertSee('Customer submitted a ticket')->assertSee('Loans');
        $this->get(route('system-history.show', $ticketHistory->id))->assertOk();
        $this->get(route('system-history.show', $otherDepartmentEvent->id))->assertNotFound();
        $this->get(route('system-history.show', $otherPermissionEvent->id))->assertNotFound();
    }

    private function staff(StaffRole $role, ?Department $department = null): User
    {
        $number = ++$this->sequence;
        $department ??= Department::customerRelations();

        return User::factory()->create([
            'employee_id' => 'TICKET-EMP-'.$number,
            'name' => 'Ticket Staff '.$number,
            'username' => 'ticket-staff-'.$number,
            'email' => 'ticket-staff-'.$number.'@example.test',
            'role' => $role,
            'department_id' => $role === StaffRole::SuperAdmin ? null : $department?->id,
            'is_active' => true,
        ]);
    }

    private function history(string $type, string $domain, Department $department, User $actor): SystemHistoryEvent
    {
        $number = ++$this->sequence;

        return SystemHistoryEvent::query()->create([
            'event_type' => $type,
            'event_domain' => $domain,
            'occurred_at' => now('UTC'),
            'actor_user_id' => $actor->id,
            'actor_snapshot' => ['id' => $actor->id, 'name' => $actor->name, 'role' => $actor->role->value],
            'department_id' => $department->id,
            'department_snapshot' => ['id' => $department->id, 'name' => $department->name, 'code' => $department->code],
            'details' => [],
            'source_type' => 'fixture',
            'source_id' => 'ticket-history-'.$number,
            'deduplication_key' => 'ticket-history-'.$number,
            'created_at' => now('UTC'),
        ]);
    }
}
