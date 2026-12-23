<?php

namespace App\Services;

use App\Enums\TicketActorType;
use App\Enums\TicketEventType;
use App\Enums\TicketIntakeSource;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

class TicketAuditRecorder
{
    public function __construct(private SystemHistoryWriter $historyWriter) {}

    public function recordInitialSubmission(Ticket $ticket, ?User $actor = null): TicketEvent
    {
        if (! $ticket->exists || $ticket->getKey() === null) {
            throw new LogicException('Ticket audit events require a persisted ticket.');
        }

        if (DB::transactionLevel() < 1) {
            throw new LogicException('Ticket events must be recorded inside the ticket creation transaction.');
        }

        $eventType = match ($ticket->intake_source) {
            TicketIntakeSource::CustomerSubmitted => TicketEventType::CustomerSubmitted,
            TicketIntakeSource::StaffEncoded => TicketEventType::StaffEncoded,
        };
        $actorType = $actor === null ? TicketActorType::Customer : TicketActorType::Staff;

        if (($eventType === TicketEventType::CustomerSubmitted && ($actor !== null || $ticket->encoded_by_user_id !== null))
            || ($eventType === TicketEventType::StaffEncoded && ($actor === null || (int) $ticket->encoded_by_user_id !== (int) $actor->id))) {
            throw new LogicException('Ticket submission attribution does not match its intake source.');
        }

        $event = $ticket->events()->make([
            'event_type' => $eventType,
            'actor_type' => $actorType,
            'actor_user_id' => $actor?->id,
            'department_id' => $ticket->assigned_department_id ?? $ticket->customer_selected_department_id,
            'occurred_at' => $ticket->submitted_at,
        ]);
        $event->forceFill(['safe_details' => [
            'category' => $ticket->category->value,
            'priority' => $ticket->priority->value,
            'intake_source' => $ticket->intake_source->value,
        ]])->save();

        $this->historyWriter->recordTicketEvent($event, $actor);

        return $event;
    }
}
