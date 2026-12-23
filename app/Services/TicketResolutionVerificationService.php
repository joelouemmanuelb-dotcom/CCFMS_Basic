<?php

namespace App\Services;

use App\Enums\ResolutionDecision;
use App\Enums\TicketActorType;
use App\Enums\TicketEventType;
use App\Enums\TicketStatus;
use App\Models\ResolutionReport;
use App\Models\ResolutionVerification;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketResolutionVerificationService
{
    public function __construct(
        private TicketAuthorization $authorization,
        private TicketActivityRecorder $activityRecorder,
    ) {}

    public function decide(
        User $verifier,
        Ticket $ticket,
        ResolutionReport $report,
        ResolutionDecision $decision,
        ?string $reason,
        ?int $expectedLatestDecisionId,
    ): ResolutionVerification {
        $reason = trim((string) $reason);
        if (mb_strlen($reason) > 5000
            || (in_array($decision, [ResolutionDecision::ChangesRequested, ResolutionDecision::Rejected], true) && $reason === '')) {
            throw ValidationException::withMessages(['decision_reason' => 'Provide a reason of up to 5,000 characters for this decision.']);
        }

        return DB::transaction(function () use ($verifier, $ticket, $report, $decision, $reason, $expectedLatestDecisionId): ResolutionVerification {
            $lockedTicket = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            $freshVerifier = User::query()->findOrFail($verifier->id);
            if (! $this->authorization->canVerifyResolution($freshVerifier, $lockedTicket)) {
                throw new AuthorizationException;
            }

            $latestReport = ResolutionReport::query()
                ->where('ticket_id', $lockedTicket->id)
                ->orderByDesc('version_number')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();
            if ($latestReport === null || (int) $latestReport->id !== (int) $report->id) {
                throw ValidationException::withMessages(['resolution_report' => 'Only the current report revision may be verified.']);
            }

            $latestDecision = ResolutionVerification::query()
                ->where('resolution_report_id', $latestReport->id)
                ->orderByDesc('decision_sequence')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();
            if (($latestDecision?->id === null ? null : (int) $latestDecision->id) !== $expectedLatestDecisionId) {
                throw ValidationException::withMessages(['decision' => 'This report changed after the verification page was opened. Reload and review its current state.']);
            }

            if ($latestDecision !== null) {
                $currentReopenedCount = $lockedTicket->events()
                    ->where('event_type', TicketEventType::TicketReopened->value)
                    ->count();
                if ($latestDecision->decision !== ResolutionDecision::Verified
                    || (int) $latestDecision->reopened_event_count >= $currentReopenedCount) {
                    throw ValidationException::withMessages(['decision' => 'A new report revision is required before another decision can be recorded.']);
                }
            }

            $verification = new ResolutionVerification;
            $verification->forceFill([
                'resolution_report_id' => $latestReport->id,
                'report_version_number' => $latestReport->version_number,
                'decision_sequence' => (int) ResolutionVerification::query()->where('resolution_report_id', $latestReport->id)->max('decision_sequence') + 1,
                'reopened_event_count' => (int) $lockedTicket->events()->where('event_type', TicketEventType::TicketReopened->value)->count(),
                'verifier_user_id' => $freshVerifier->id,
                'decision' => $decision,
                'decision_reason' => $reason === '' ? null : $reason,
                'decided_at' => now('UTC'),
            ])->save();

            if ($decision !== ResolutionDecision::Verified) {
                $previousStatus = $lockedTicket->status;
                $statusChanged = $previousStatus !== TicketStatus::InProgress;
                $lockedTicket->forceFill([
                    'status' => TicketStatus::InProgress,
                    'resolved_at' => null,
                    'closed_at' => null,
                    'done_confirmed_at' => null,
                    'customer_access_expires_at' => null,
                    'archived_at' => null,
                ])->save();
                if ($statusChanged) {
                    $this->activityRecorder->record(
                        $lockedTicket,
                        TicketEventType::StatusChanged,
                        TicketActorType::Staff,
                        $freshVerifier,
                        ['previous_status' => $previousStatus->value, 'new_status' => TicketStatus::InProgress->value],
                    );
                }
            }

            $this->activityRecorder->record(
                $lockedTicket,
                TicketEventType::ResolutionVerificationDecided,
                TicketActorType::Staff,
                $freshVerifier,
                [
                    'resolution_verification_id' => (int) $verification->id,
                    'resolution_report_id' => (int) $latestReport->id,
                    'version_number' => (int) $latestReport->version_number,
                    'decision' => $decision->value,
                ],
            );

            return $verification;
        });
    }
}
