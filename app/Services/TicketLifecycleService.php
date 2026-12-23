<?php

namespace App\Services;

use App\Enums\TicketActorType;
use App\Enums\TicketCrPermission;
use App\Enums\TicketEventType;
use App\Enums\TicketStatus;
use App\Models\ResolutionReport;
use App\Models\ResolutionVerification;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketLifecycleService
{
    public function __construct(private TicketAuthorization $authorization, private TicketActivityRecorder $events) {}

    public function transition(User $actor, Ticket $ticket, TicketStatus $next): Ticket
    {
        return DB::transaction(function () use ($actor, $ticket, $next): Ticket {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            if (! $this->authorization->canChangeTicket($actor, $locked, TicketCrPermission::Lifecycle)) {
                throw new AuthorizationException;
            }
            $current = $locked->status;
            $allowed = [
                TicketStatus::Submitted->value => [TicketStatus::Open],
                TicketStatus::Open->value => [TicketStatus::InProgress],
                TicketStatus::InProgress->value => [TicketStatus::AwaitingCustomer, TicketStatus::Resolved],
                TicketStatus::AwaitingCustomer->value => [TicketStatus::InProgress, TicketStatus::Resolved],
                TicketStatus::Resolved->value => [TicketStatus::Closed],
                TicketStatus::Closed->value => [],
            ];
            $reopening = in_array($current, [TicketStatus::InProgress, TicketStatus::AwaitingCustomer, TicketStatus::Resolved, TicketStatus::Closed], true) && $next === TicketStatus::Open;
            if (! $reopening && ! in_array($next, $allowed[$current->value], true)) {
                throw ValidationException::withMessages(['status' => 'This ticket status transition is not permitted.']);
            }
            if ($next === TicketStatus::Resolved && ! $this->hasCurrentVerifiedResolution($locked)) {
                throw ValidationException::withMessages(['status' => 'A current resolution report must be verified before this ticket can be resolved.']);
            }
            $previous = $current;
            $locked->forceFill([
                'status' => $next,
                'resolved_at' => $next === TicketStatus::Resolved ? now('UTC') : ($reopening ? null : $locked->resolved_at),
                'closed_at' => $next === TicketStatus::Closed ? now('UTC') : ($reopening ? null : $locked->closed_at),
                'done_confirmed_at' => $next === TicketStatus::Resolved ? now('UTC') : ($reopening ? null : $locked->done_confirmed_at),
                'customer_access_expires_at' => $next === TicketStatus::Resolved ? now('UTC')->addHours(48) : ($reopening ? null : $locked->customer_access_expires_at),
                'archived_at' => $reopening ? null : $locked->archived_at,
            ])->save();
            $this->events->record($locked, $reopening ? TicketEventType::TicketReopened : TicketEventType::StatusChanged, TicketActorType::Staff, $actor, ['previous_status' => $previous->value, 'new_status' => $next->value]);

            return $locked->refresh();
        });
    }

    private function hasCurrentVerifiedResolution(Ticket $ticket): bool
    {
        $latestReport = ResolutionReport::query()
            ->where('ticket_id', $ticket->id)
            ->orderByDesc('version_number')
            ->orderByDesc('id')
            ->first();
        if ($latestReport === null) {
            return false;
        }

        $latestDecision = ResolutionVerification::query()
            ->where('resolution_report_id', $latestReport->id)
            ->orderByDesc('decision_sequence')
            ->orderByDesc('id')
            ->first();
        if ($latestDecision?->decision?->value !== 'verified') {
            return false;
        }

        $currentReopenedCount = $ticket->events()
            ->where('event_type', TicketEventType::TicketReopened->value)
            ->count();

        return (int) $latestDecision->reopened_event_count === $currentReopenedCount;
    }
}
