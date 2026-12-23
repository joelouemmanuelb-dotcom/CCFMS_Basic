<?php

namespace App\Services;

use App\Enums\StaffRole;
use App\Enums\TicketActorType;
use App\Enums\TicketCategory;
use App\Enums\TicketCrPermission;
use App\Enums\TicketEventType;
use App\Enums\TicketIntakeChannel;
use App\Enums\TicketIntakeSource;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketFollowUpService
{
    public function __construct(
        private TicketAuthorization $authorization,
        private TicketAccessService $accessService,
        private TicketAuditRecorder $auditRecorder,
        private TicketActivityRecorder $events,
    ) {}

    public function createStaff(User $actor, Ticket $previous, array $data, ?bool $unresolved): Ticket
    {
        return $this->create($previous, $data, $actor, false, $unresolved);
    }

    public function createCustomer(Request $request, Ticket $previous, array $data, ?bool $unresolved): Ticket
    {
        if ($this->accessService->ticketForSessionGrant($request, $previous) === null) {
            throw new AuthorizationException;
        }

        return $this->create($previous, $data, null, true, $unresolved);
    }

    private function create(Ticket $previous, array $data, ?User $actor, bool $customer, ?bool $unresolved): Ticket
    {
        return DB::transaction(function () use ($previous, $data, $actor, $customer, $unresolved): Ticket {
            $original = Ticket::query()->lockForUpdate()->findOrFail($previous->id);
            if ($customer) {
                if ($this->accessService->ticketForSessionGrant(request(), $original) === null) {
                    throw new AuthorizationException;
                }
            } elseif ($actor === null || ! $this->authorization->canView($actor, $original)
                || ($actor->role === StaffRole::Cr && ! $this->authorization->canPerformCrAction($actor, $original, TicketCrPermission::FollowUp))) {
                throw new AuthorizationException;
            }
            $requiresAnswer = in_array($original->status, [TicketStatus::Resolved, TicketStatus::Closed], true);
            if ($requiresAnswer && $unresolved === null) {
                throw ValidationException::withMessages(['follow_up_is_unresolved' => 'Answer whether the previous issue remains unresolved.']);
            }
            if (! $requiresAnswer && $unresolved !== null) {
                throw ValidationException::withMessages(['follow_up_is_unresolved' => 'This question applies only to resolved or closed tickets.']);
            }
            $department = Department::availableForStaffAssignment()->lockForUpdate()->find($original->customer_selected_department_id);
            if ($department === null) {
                throw ValidationException::withMessages(['ticket' => 'The previous ticket department is no longer available for intake.']);
            }
            $source = $customer ? TicketIntakeSource::CustomerSubmitted : TicketIntakeSource::StaffEncoded;
            $ticket = new Ticket;
            $ticket->forceFill([
                'public_reference' => Ticket::generatePublicReference(),
                'category' => TicketCategory::from($data['category']),
                'priority' => $requiresAnswer && $unresolved === true ? TicketPriority::Critical : TicketPriority::Normal,
                'intake_source' => $source,
                'intake_channel' => $customer ? TicketIntakeChannel::PublicWeb : TicketIntakeChannel::StaffEncoded,
                'status' => TicketStatus::Submitted,
                'customer_name' => $data['customer_name'], 'subject' => $data['subject'],
                'customer_email' => $data['customer_email'] ?? null, 'customer_phone' => $data['customer_phone'] ?? null,
                'customer_description' => $data['customer_description'],
                'privacy_acknowledged_at' => $customer ? now('UTC') : null,
                'submitted_at' => now('UTC'),
                'customer_selected_department_id' => $department->id,
                'customer_selected_department_name' => $original->customer_selected_department_name,
                'customer_selected_department_code' => $original->customer_selected_department_code,
                'encoded_by_user_id' => $actor?->id,
                'encoded_by_snapshot' => $actor === null ? null : $this->staffSnapshot($actor),
                'follow_up_of_ticket_id' => $original->id,
                'follow_up_is_unresolved' => $unresolved,
            ])->save();
            $this->auditRecorder->recordInitialSubmission($ticket, $actor);
            $this->events->record($ticket, TicketEventType::FollowUpCreated, $customer ? TicketActorType::Customer : TicketActorType::Staff, $actor, [
                'previous_ticket_id' => (int) $original->id,
                'follow_up_ticket_id' => (int) $ticket->id,
                'follow_up_is_unresolved' => $unresolved ?? false,
            ]);

            return $ticket;
        });
    }

    private function staffSnapshot(User $actor): array
    {
        return ['id' => (int) $actor->id, 'name' => (string) $actor->name, 'employee_id' => (string) $actor->employee_id, 'username' => (string) $actor->username, 'role' => $actor->role->value, 'department_id' => $actor->department_id];
    }
}
