<?php

namespace App\Services;

use App\Enums\StaffRole;
use App\Enums\TicketCategory;
use App\Enums\TicketIntakeChannel;
use App\Enums\TicketIntakeSource;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class TicketIntakeService
{
    public function __construct(
        private TicketAuditRecorder $auditRecorder,
        private TicketAccessService $accessService,
        private TicketAuthorization $authorization,
        private TicketRoutingService $routingService,
    ) {}

    /** @return array{ticket: Ticket, access_token: string} */
    public function submitPublic(array $data, Department $department, string $submissionKey): array
    {
        $submissionHash = hash('sha256', $submissionKey);

        try {
            return DB::transaction(function () use ($data, $department, $submissionHash): array {
                $existingTicket = Ticket::query()->where('public_submission_key_hash', $submissionHash)->lockForUpdate()->first();
                if ($existingTicket !== null) {
                    return [
                        'ticket' => $existingTicket,
                        'access_token' => $this->accessService->issue($existingTicket),
                    ];
                }

                $ticket = $this->createTicket($data, $department, null, $submissionHash, TicketIntakeSource::CustomerSubmitted, TicketIntakeChannel::PublicWeb);
                $ticket->forceFill(['assigned_department_id' => $department->id])->save();
                $this->auditRecorder->recordInitialSubmission($ticket);
                $this->routingService->detect($ticket);
                $rawToken = $this->accessService->issue($ticket);

                return ['ticket' => $ticket, 'access_token' => $rawToken];
            });
        } catch (QueryException $exception) {
            $ticket = Ticket::query()->where('public_submission_key_hash', $submissionHash)->first();
            if ($ticket === null) {
                throw $exception;
            }

            return ['ticket' => $ticket, 'access_token' => $this->accessService->issue($ticket)];
        }
    }

    public function submitStaff(array $data, Department $department, User $encoder): Ticket
    {
        return DB::transaction(function () use ($data, $department, $encoder): Ticket {
            $this->authorizeStaffIntake($encoder, $department);
            $ticket = $this->createTicket($data, $department, $encoder, null, TicketIntakeSource::StaffEncoded, TicketIntakeChannel::StaffEncoded);
            $ticket->forceFill(['assigned_department_id' => $department->id])->save();
            $this->auditRecorder->recordInitialSubmission($ticket, $encoder);
            $this->routingService->detect($ticket);

            return $ticket;
        });
    }

    private function authorizeStaffIntake(User $encoder, Department $department): void
    {
        if (! $this->authorization->canCreateIntake($encoder)) {
            throw new AuthorizationException;
        }

        if ($encoder->role === StaffRole::DepartmentStaff
            && (int) $encoder->department_id !== (int) $department->id) {
            throw new AuthorizationException;
        }
    }

    private function createTicket(
        array $data,
        Department $department,
        ?User $encoder,
        ?string $submissionHash,
        TicketIntakeSource $source,
        TicketIntakeChannel $channel,
    ): Ticket {
        $department = Department::availableForStaffAssignment()->lockForUpdate()->findOrFail($department->getKey());
        $ticket = new Ticket;
        $ticket->forceFill([
            'public_reference' => Ticket::generatePublicReference(),
            'category' => TicketCategory::from($data['category']),
            'priority' => $source === TicketIntakeSource::CustomerSubmitted
                ? TicketPriority::Normal
                : TicketPriority::from($data['priority']),
            'intake_source' => $source,
            'intake_channel' => $channel,
            'status' => TicketStatus::Submitted,
            'customer_name' => $data['customer_name'],
            'subject' => $data['subject'],
            'customer_email' => $data['customer_email'] ?? null,
            'customer_phone' => $data['customer_phone'] ?? null,
            'customer_description' => $data['customer_description'],
            'privacy_acknowledged_at' => $encoder === null ? now('UTC') : null,
            'submitted_at' => now('UTC'),
            'customer_selected_department_id' => $department->id,
            'customer_selected_department_name' => $department->name,
            'customer_selected_department_code' => $department->code,
            'encoded_by_user_id' => $encoder?->id,
            'encoded_by_snapshot' => $encoder === null ? null : $this->encoderSnapshot($encoder),
            'public_submission_key_hash' => $submissionHash,
        ]);
        $ticket->save();

        return $ticket;
    }

    private function encoderSnapshot(User $encoder): array
    {
        $department = $encoder->department;

        return [
            'id' => (int) $encoder->id,
            'name' => (string) $encoder->name,
            'employee_id' => (string) $encoder->employee_id,
            'username' => (string) $encoder->username,
            'role' => $encoder->role->value,
            'department_id' => $department?->id,
            'department_name' => $department?->name,
            'department_code' => $department?->code,
        ];
    }
}
