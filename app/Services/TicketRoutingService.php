<?php

namespace App\Services;

use App\Enums\StaffRole;
use App\Enums\TicketActorType;
use App\Enums\TicketEventType;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketRoutingWarning;
use App\Models\TicketTransfer;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketRoutingService
{
    public function __construct(private TicketAuthorization $authorization, private TicketActivityRecorder $activity, private SystemNotificationService $notifications) {}

    public function routingContext(Ticket $ticket): array
    {
        $rows = $this->applicableMappings($ticket);

        return ['category' => $ticket->category->value, 'subcategory' => $ticket->subcategory, 'department_id' => $ticket->assigned_department_id, 'expected_department_ids' => $rows->pluck('department_id')->map(fn ($id): int => (int) $id)->unique()->values()->all(), 'mappings' => $this->mappingSnapshots($rows)];
    }

    public function detect(Ticket $ticket, ?array $previousContext = null, ?User $actor = null, string $operation = 'routing_recheck', ?string $reason = null): ?TicketRoutingWarning
    {
        return DB::transaction(function () use ($ticket, $previousContext, $actor, $operation, $reason): ?TicketRoutingWarning {
            $currentTicket = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            $rows = $this->applicableMappings($currentTicket);
            $expectedIds = $rows->pluck('department_id')->map(fn ($id): int => (int) $id)->unique()->values()->all();
            $mappingSnapshots = $this->mappingSnapshots($rows);
            $isMismatch = $expectedIds !== [] && ! in_array((int) $currentTicket->assigned_department_id, $expectedIds, true);
            $pending = TicketRoutingWarning::query()->where('ticket_id', $currentTicket->id)->where('state', 'pending')->lockForUpdate()->get();
            $matching = $pending->first(fn (TicketRoutingWarning $warning): bool => $warning->origin_category === $currentTicket->category->value
                && $warning->origin_subcategory === $currentTicket->subcategory
                && (int) $warning->origin_assigned_department_id === (int) $currentTicket->assigned_department_id
                && ($warning->origin_expected_department_ids ?? []) === $expectedIds
                && ($warning->origin_mapping_snapshots ?? []) === $mappingSnapshots);
            $replacement = $isMismatch && $pending->reject(fn (TicketRoutingWarning $warning): bool => $warning->is($matching))->isNotEmpty()
                ? $this->createWarning($currentTicket, $rows, $expectedIds)
                : null;
            foreach ($pending->reject(fn (TicketRoutingWarning $warning): bool => $warning->is($matching)) as $obsolete) {
                $old = $previousContext ?? ['category' => $obsolete->origin_category, 'subcategory' => $obsolete->origin_subcategory, 'department_id' => $obsolete->origin_assigned_department_id, 'expected_department_ids' => $obsolete->origin_expected_department_ids, 'mappings' => $obsolete->origin_mapping_snapshots];
                $new = ['category' => $currentTicket->category->value, 'subcategory' => $currentTicket->subcategory, 'department_id' => $currentTicket->assigned_department_id, 'expected_department_ids' => $expectedIds, 'mappings' => $mappingSnapshots];
                DB::table('ticket_warning_supersessions')->insertOrIgnore(['warning_id' => $obsolete->id, 'replacement_warning_id' => $replacement?->id, 'reason' => $reason ?? ($isMismatch ? 'Routing context changed; a new mismatch warning applies.' : 'Routing context changed; no mismatch remains.'), 'operation' => $operation, 'actor_type' => $actor === null ? 'system' : 'staff', 'actor_user_id' => $actor?->id, 'old_context' => json_encode($old), 'new_context' => json_encode($new), 'old_category' => $old['category'] ?? null, 'old_subcategory' => $old['subcategory'] ?? null, 'new_category' => $currentTicket->category->value, 'new_subcategory' => $currentTicket->subcategory, 'old_department_id' => $old['department_id'] ?? null, 'new_department_id' => $currentTicket->assigned_department_id, 'old_expected_department_ids' => isset($old['expected_department_ids']) ? json_encode($old['expected_department_ids']) : null, 'new_expected_department_ids' => json_encode($expectedIds), 'old_mappings' => isset($old['mappings']) ? json_encode($old['mappings']) : null, 'new_mappings' => json_encode($mappingSnapshots), 'occurred_at' => now('UTC')]);
                $obsolete->forceFill(['state' => 'superseded', 'decision' => 'superseded', 'review_reason' => 'Routing context changed.', 'reviewed_at' => now('UTC')])->save();
            }
            if (! $isMismatch) {
                return null;
            }

            return $matching ?? $replacement ?? $this->createWarning($currentTicket, $rows, $expectedIds);
        });
    }

    private function applicableMappings(Ticket $ticket): Collection
    {
        return DB::table('ticket_department_responsibilities')->where('category', $ticket->category->value)->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('subcategory')->orWhere('subcategory', $ticket->subcategory))
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('departments')->whereColumn('departments.id', 'ticket_department_responsibilities.department_id')->where('departments.is_active', true))->orderBy('id')->get();
    }

    private function mappingSnapshots(Collection $rows): array
    {
        return $rows->map(fn ($mapping): array => ['id' => (int) $mapping->id, 'category' => $mapping->category, 'subcategory' => $mapping->subcategory, 'department_id' => (int) $mapping->department_id, 'is_primary' => (bool) $mapping->is_primary, 'is_active' => (bool) $mapping->is_active])->values()->all();
    }

    private function createWarning(Ticket $ticket, Collection $rows, array $expectedIds): TicketRoutingWarning
    {
        $message = count($expectedIds) === 1 ? 'Responsibility mapping expects department '.$expectedIds[0].'; validate the current assignment.' : 'Multiple responsible departments apply; validate the current assignment.';
        $warning = TicketRoutingWarning::query()->create(['ticket_id' => $ticket->id, 'department_id' => $ticket->assigned_department_id, 'outcome' => count($expectedIds) === 1 ? 'mismatch' : 'ambiguous', 'explanation' => $message, 'expected_department_ids' => $expectedIds, 'origin_category' => $ticket->category->value, 'origin_subcategory' => $ticket->subcategory, 'origin_assigned_department_id' => $ticket->assigned_department_id, 'origin_expected_department_ids' => $expectedIds, 'origin_mapping_snapshots' => $this->mappingSnapshots($rows)]);
        if ($warning->wasRecentlyCreated) {
            User::query()->where('department_id', $ticket->assigned_department_id)->where('is_active', true)->where('role', StaffRole::DepartmentStaff->value)->each(function (User $user) use ($warning, $ticket): void {
                try {
                    $this->notifications->operational($user, 'ticket.routing_warning', $warning->id, 'Validate routing for '.$ticket->public_reference);
                } catch (\Throwable) {
                }
            });
        }

        return $warning;
    }

    public function review(User $actor, TicketRoutingWarning $warning, string $reason, string $decision = 'dismiss'): void
    {
        DB::transaction(function () use ($actor, $warning, $reason, $decision): void {
            $locked = TicketRoutingWarning::query()->lockForUpdate()->findOrFail($warning->id);
            $ticket = Ticket::query()->lockForUpdate()->findOrFail($locked->ticket_id);
            if (! $this->authorization->canTransferDepartment($actor, $ticket) || (int) $actor->department_id !== (int) $locked->department_id) {
                throw new AuthorizationException;
            }
            if ($locked->state !== 'pending') {
                throw ValidationException::withMessages(['warning' => 'This warning has already been reviewed.']);
            }
            if (! in_array($decision, ['validate', 'dismiss'], true)) {
                throw ValidationException::withMessages(['decision' => 'Choose validate or dismiss.']);
            }
            $locked->forceFill(['state' => 'resolved', 'decision' => $decision, 'reviewed_by_user_id' => $actor->id, 'review_reason' => $reason, 'reviewed_at' => now('UTC')])->save();
            $this->activity->record($ticket, TicketEventType::RoutingWarningReviewed, TicketActorType::Staff, $actor, ['warning_id' => (int) $locked->id, 'decision' => 'dismissed', 'reason' => $reason], $ticket->assigned_department_id);
        });
    }

    public function transfer(User $actor, Ticket $ticket, int $destinationId, string $reason, ?int $receivingStaffId = null): TicketTransfer
    {
        return DB::transaction(function () use ($actor, $ticket, $destinationId, $reason, $receivingStaffId): TicketTransfer {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            if (! $this->authorization->canTransferDepartment($actor, $locked)) {
                throw new AuthorizationException;
            }
            $destination = Department::availableForStaffAssignment()->lockForUpdate()->find($destinationId);
            if ($destination === null || (int) $destination->id === (int) $locked->assigned_department_id) {
                throw ValidationException::withMessages(['department_id' => 'Choose a different active destination department.']);
            }
            $receivingStaff = $receivingStaffId === null ? null : User::query()->lockForUpdate()->whereKey($receivingStaffId)->where('is_active', true)->where('role', StaffRole::DepartmentStaff->value)->where('department_id', $destination->id)->first();
            if ($receivingStaffId !== null && $receivingStaff === null) {
                throw ValidationException::withMessages(['assigned_staff_id' => 'Choose active Department Staff in the destination department.']);
            }
            $previous = Department::query()->findOrFail($locked->assigned_department_id);
            $oldRoutingContext = $this->routingContext($locked);
            $transfer = TicketTransfer::query()->create(['ticket_id' => $locked->id, 'ticket_reference' => $locked->public_reference, 'from_department_id' => $previous->id, 'to_department_id' => $destination->id, 'transferred_by_user_id' => $actor->id, 'assigned_staff_id' => $receivingStaff?->id, 'reason' => $reason, 'transferred_at' => now('UTC')]);
            $locked->forceFill(['assigned_department_id' => $destination->id, 'assigned_staff_id' => $receivingStaff?->id])->save();
            $this->activity->record($locked, TicketEventType::DepartmentTransferCompleted, TicketActorType::Staff, $actor, ['transfer_id' => (int) $transfer->id, 'previous_department_id' => (int) $previous->id, 'new_department_id' => (int) $destination->id, 'reason' => $reason], (int) $destination->id);
            User::query()->where('department_id', $destination->id)->where('is_active', true)->where('role', StaffRole::DepartmentStaff->value)->each(fn (User $user) => $this->notifications->operational($user, 'ticket.transfer.incoming', $transfer->id, 'Ticket '.$locked->public_reference.' transferred to your department'));
            User::query()->where('department_id', $previous->id)->where('is_active', true)->where('role', StaffRole::DepartmentStaff->value)->each(fn (User $user) => $this->notifications->operational($user, 'ticket.transfer.outgoing', $transfer->id, 'Ticket '.$locked->public_reference.' transferred out'));
            $this->detect($locked->refresh(), $oldRoutingContext, $actor, 'ticket_transferred', 'Ticket transferred to another department.');

            return $transfer;
        });
    }
}
