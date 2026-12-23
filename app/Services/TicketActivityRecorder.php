<?php

namespace App\Services;

use App\Enums\TicketActorType;
use App\Enums\TicketEventType;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

class TicketActivityRecorder
{
    public function __construct(private SystemHistoryWriter $historyWriter) {}

    public function record(Ticket $ticket, TicketEventType $type, TicketActorType $actorType, ?User $actor, array $details, ?int $departmentId = null): TicketEvent
    {
        if (DB::transactionLevel() < 1 || ! $ticket->exists) {
            throw new LogicException('Ticket activity must be recorded for a persisted ticket inside its transaction.');
        }
        if (($actorType === TicketActorType::Staff) !== ($actor !== null)) {
            throw new InvalidArgumentException('Ticket event actor attribution is invalid.');
        }
        if ($actorType !== TicketActorType::Staff && ! ($actorType === TicketActorType::Customer && $type === TicketEventType::FollowUpCreated)) {
            throw new InvalidArgumentException('Only customer follow-up events may use customer attribution.');
        }
        $allowed = match ($type) {
            TicketEventType::StatusChanged => ['previous_status', 'new_status'],
            TicketEventType::TicketReopened => ['previous_status', 'new_status'],
            TicketEventType::AssignmentChanged => ['previous_staff_id', 'new_staff_id', 'previous_staff_name', 'new_staff_name'],
            TicketEventType::DepartmentChanged => ['previous_department_id', 'new_department_id', 'previous_department_name', 'previous_department_code', 'new_department_name', 'new_department_code'],
            TicketEventType::PriorityChanged => ['previous_priority', 'new_priority'],
            TicketEventType::FollowUpCreated => ['previous_ticket_id', 'follow_up_ticket_id', 'follow_up_is_unresolved'],
            TicketEventType::RoutingWarningReviewed => ['warning_id', 'decision', 'reason'],
            TicketEventType::DepartmentTransferCompleted => ['transfer_id', 'previous_department_id', 'new_department_id', 'reason'],
            TicketEventType::ClassificationChanged => ['previous_category', 'new_category', 'previous_subcategory', 'new_subcategory'],
            TicketEventType::ResolutionReportSubmitted => ['resolution_report_id', 'version_number', 'state', 'character_count'],
            TicketEventType::ResolutionReportRevised => ['resolution_report_id', 'version_number', 'state', 'character_count'],
            TicketEventType::ResolutionEvidenceUploaded => ['resolution_report_id', 'version_number', 'evidence_id', 'mime_type', 'file_extension', 'byte_size'],
            TicketEventType::ResolutionVerificationDecided => ['resolution_verification_id', 'resolution_report_id', 'version_number', 'decision'],
            default => throw new InvalidArgumentException('This event type is not a ticket activity event.'),
        };
        if (array_diff(array_keys($details), $allowed) !== []) {
            throw new InvalidArgumentException('Ticket event details contain unsupported fields.');
        }
        $event = $ticket->events()->make([
            'event_type' => $type,
            'actor_type' => $actorType,
            'actor_user_id' => $actor?->id,
            'department_id' => $departmentId ?? $ticket->assigned_department_id ?? $ticket->customer_selected_department_id,
            'occurred_at' => now('UTC'),
        ]);
        $event->forceFill(['safe_details' => $details])->save();
        $historyDetails = $details;
        foreach ($historyDetails as $key => $value) {
            if ($value === null) {
                $historyDetails[$key] = 'none';
            }
        }
        $this->historyWriter->recordTicketActivityEvent($event, $actor, $historyDetails);

        return $event;
    }
}
