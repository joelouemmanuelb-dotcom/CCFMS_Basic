<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Enums\TicketActorType;
use App\Enums\TicketEventType;
use App\Models\Department;
use App\Models\SystemHistoryEvent;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Services\TicketClassificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class TicketClassificationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_classification_change_updates_classification_and_records_attributed_event(): void
    {
        $department = Department::create(['name' => 'Classification Original', 'code' => 'CO']);
        $actor = User::factory()->create(['role' => StaffRole::SuperAdmin]);
        $ticket = Ticket::factory()->create([
            'category' => 'complaint',
            'subcategory' => 'leak',
            'customer_name' => 'Original Customer',
            'subject' => 'Original Subject',
            'customer_email' => 'original@example.test',
            'customer_phone' => '555-0101',
            'customer_description' => 'Original customer supplied description.',
            'customer_selected_department_id' => $department->id,
            'customer_selected_department_name' => $department->name,
            'customer_selected_department_code' => $department->code,
        ]);
        $originalSubmission = collect([
            'public_reference', 'intake_source', 'intake_channel', 'customer_name', 'subject',
            'customer_email', 'customer_phone', 'customer_description', 'submitted_at',
            'customer_selected_department_id', 'customer_selected_department_name', 'customer_selected_department_code',
        ])->mapWithKeys(fn (string $field): array => [$field => $ticket->getRawOriginal($field)])->all();
        $originalSubmission['submitted_at'] = $ticket->submitted_at->copy()->utc()->format('Y-m-d H:i:s.u');

        $updated = app(TicketClassificationService::class)->update($actor, $ticket, 'request', 'connection');
        $freshTicket = $updated->fresh();
        $persistedSubmission = collect(array_keys($originalSubmission))
            ->mapWithKeys(fn (string $field): array => [$field => $freshTicket->getRawOriginal($field)])
            ->all();
        $persistedSubmission['submitted_at'] = $freshTicket->submitted_at->copy()->utc()->format('Y-m-d H:i:s.u');

        $this->assertSame('request', $freshTicket->category->value);
        $this->assertSame('connection', $freshTicket->subcategory);
        $this->assertSame($originalSubmission, $persistedSubmission);
        $this->assertDatabaseHas('ticket_events', [
            'ticket_id' => $ticket->id,
            'event_type' => TicketEventType::ClassificationChanged->value,
            'actor_type' => TicketActorType::Staff->value,
            'actor_user_id' => $actor->id,
        ]);

        $event = TicketEvent::query()->where('ticket_id', $ticket->id)->where('event_type', TicketEventType::ClassificationChanged)->firstOrFail();
        $this->assertSame([
            'previous_category' => 'complaint',
            'new_category' => 'request',
            'previous_subcategory' => 'leak',
            'new_subcategory' => 'connection',
        ], $event->safe_details);
        $history = SystemHistoryEvent::query()->where('source_type', 'ticket_event')->where('source_id', (string) $event->id)->firstOrFail();
        $this->assertSame('ticket.classification_changed', $history->event_type);
        $this->assertSame($actor->id, $history->actor_user_id);
        $this->assertSame(['ticket_id' => $ticket->id, 'previous_category' => 'complaint', 'new_category' => 'request', 'previous_subcategory' => 'leak', 'new_subcategory' => 'connection'], $history->details);
    }

    public function test_unauthorized_classification_change_is_rejected_without_ticket_or_event_changes(): void
    {
        $ticket = Ticket::factory()->create(['category' => 'complaint', 'subcategory' => 'leak']);
        $actor = User::factory()->create(['role' => StaffRole::Cr]);

        try {
            app(TicketClassificationService::class)->update($actor, $ticket, 'request', 'connection');
            $this->fail('An unauthorized actor must not reclassify a ticket.');
        } catch (AuthorizationException) {
            $this->assertSame('complaint', $ticket->fresh()->category->value);
            $this->assertSame('leak', $ticket->fresh()->subcategory);
            $this->assertSame(0, TicketEvent::query()->where('ticket_id', $ticket->id)->where('event_type', TicketEventType::ClassificationChanged)->count());
        }
    }

    public function test_original_customer_information_remains_database_immutable_after_classification_is_allowed(): void
    {
        $ticket = Ticket::factory()->create(['customer_description' => 'Keep this original text.']);

        try {
            DB::transaction(fn () => DB::table('tickets')->where('id', $ticket->id)->update(['customer_description' => 'Changed text.']));
            $this->fail('Customer-submitted ticket information must remain immutable.');
        } catch (QueryException) {
            $this->assertSame('Keep this original text.', $ticket->fresh()->customer_description);
        }
    }

    public function test_sqlite_classification_migration_rebuild_preserves_events_indexes_foreign_keys_and_triggers(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('This test exercises the SQLite-specific migration rebuild.');
        }

        $ticket = Ticket::factory()->create();
        $event = $ticket->events()->make([
            'event_type' => TicketEventType::CustomerSubmitted,
            'actor_type' => TicketActorType::Customer,
            'department_id' => $ticket->customer_selected_department_id,
            'occurred_at' => now('UTC'),
        ]);
        $event->forceFill(['safe_details' => ['reference' => $ticket->public_reference]])->save();
        $migration = require database_path('migrations/2026_12_23_000006_allow_classification_ticket_event.php');

        $migration->down();
        $migration->up();

        $this->assertSame($event->only(['id', 'ticket_id', 'event_type', 'actor_type', 'department_id', 'safe_details']), $event->fresh()->only(['id', 'ticket_id', 'event_type', 'actor_type', 'department_id', 'safe_details']));
        $indexes = collect(DB::select("PRAGMA index_list('ticket_events')"))->pluck('name')->all();
        $expectedIndexes = collect([
            'ticket_events_ticket_time_index',
            'ticket_events_type_time_index',
            'ticket_events_actor_fk_index',
            'ticket_events_department_fk_index',
        ])->sort()->values()->all();
        $this->assertSame($expectedIndexes, collect($indexes)->sort()->values()->all());
        $foreignKeys = DB::select('PRAGMA foreign_key_list(ticket_events)');
        $this->assertCount(3, $foreignKeys);
        $this->assertTrue(DB::selectOne("SELECT 1 AS found FROM sqlite_master WHERE type = 'trigger' AND name = 'ticket_events_no_update'") !== null);
        $this->assertTrue(DB::selectOne("SELECT 1 AS found FROM sqlite_master WHERE type = 'trigger' AND name = 'ticket_events_no_delete'") !== null);

        $actor = User::factory()->create(['role' => StaffRole::SuperAdmin]);
        $updatedTicket = app(TicketClassificationService::class)->update($actor, $ticket, 'request', 'connection');
        $this->assertDatabaseHas('ticket_events', [
            'ticket_id' => $updatedTicket->id,
            'event_type' => TicketEventType::ClassificationChanged->value,
            'actor_user_id' => $actor->id,
        ]);
    }

    public function test_sqlite_classification_migration_rollback_refuses_existing_classification_events(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('This test exercises the SQLite-specific migration rollback.');
        }

        $ticket = Ticket::factory()->create(['category' => 'complaint']);
        $actor = User::factory()->create(['role' => StaffRole::SuperAdmin]);
        app(TicketClassificationService::class)->update($actor, $ticket, 'request', null);
        $migration = require database_path('migrations/2026_12_23_000006_allow_classification_ticket_event.php');

        try {
            $migration->down();
            $this->fail('Rollback must refuse to remove an event type with persisted history.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('classification event history exists', $exception->getMessage());
            $this->assertDatabaseHas('ticket_events', [
                'ticket_id' => $ticket->id,
                'event_type' => TicketEventType::ClassificationChanged->value,
                'actor_user_id' => $actor->id,
            ]);
        }
    }
}
