<?php

namespace App\Services;

use App\Enums\StaffRole;
use App\Enums\TicketActorType;
use App\Enums\TicketCrPermission;
use App\Enums\TicketEventType;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketAssignmentService
{
    public function __construct(private TicketAuthorization $authorization, private TicketActivityRecorder $events, private TicketRoutingService $routing) {}

    public function assign(User $actor, Ticket $ticket, ?int $departmentId, ?int $staffId): Ticket
    {
        return DB::transaction(function () use ($actor, $ticket, $departmentId, $staffId): Ticket {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            if (! $this->authorization->canChangeTicket($actor, $locked, TicketCrPermission::Assignment)) {
                throw new AuthorizationException;
            }
            if ($actor->role === StaffRole::DepartmentStaff && $departmentId !== null && (int) $departmentId !== (int) $actor->department_id) {
                throw new AuthorizationException;
            }
            if ($departmentId === null && $staffId !== null) {
                throw ValidationException::withMessages(['assigned_department_id' => 'Choose a department for the assignee.']);
            }
            $newDepartment = $departmentId === null ? null : Department::availableForStaffAssignment()->lockForUpdate()->find($departmentId);
            if ($departmentId !== null && $newDepartment === null) {
                throw ValidationException::withMessages(['assigned_department_id' => 'Choose an active eligible department.']);
            }
            $newStaff = $staffId === null ? null : User::query()->lockForUpdate()->whereKey($staffId)->where('is_active', true)->where('role', StaffRole::DepartmentStaff->value)->where('department_id', $departmentId)->first();
            if ($staffId !== null && $newStaff === null) {
                throw ValidationException::withMessages(['assigned_staff_id' => 'Choose active Department Staff in the assigned department.']);
            }
            $oldDepartment = $locked->assigned_department_id;
            $oldRoutingContext = $this->routing->routingContext($locked);
            $oldStaff = $locked->assigned_staff_id;
            $previousDepartment = $oldDepartment === null ? null : Department::query()->findOrFail($oldDepartment);
            $previousStaff = $oldStaff === null ? null : User::query()->findOrFail($oldStaff);
            $activityDepartmentId = $departmentId ?? $oldDepartment ?? $locked->customer_selected_department_id;
            $locked->forceFill(['assigned_department_id' => $departmentId, 'assigned_staff_id' => $staffId])->save();
            if ((int) $oldDepartment !== (int) $departmentId) {
                $this->events->record($locked, TicketEventType::DepartmentChanged, TicketActorType::Staff, $actor, [
                    'previous_department_id' => $oldDepartment,
                    'new_department_id' => $departmentId,
                    'previous_department_name' => $previousDepartment?->name,
                    'previous_department_code' => $previousDepartment?->code,
                    'new_department_name' => $newDepartment?->name,
                    'new_department_code' => $newDepartment?->code,
                ], $activityDepartmentId);
            }
            if ((int) $oldStaff !== (int) $staffId) {
                $this->events->record($locked, TicketEventType::AssignmentChanged, TicketActorType::Staff, $actor, [
                    'previous_staff_id' => $oldStaff,
                    'new_staff_id' => $staffId,
                    'previous_staff_name' => $previousStaff?->name,
                    'new_staff_name' => $newStaff?->name,
                ], $activityDepartmentId);
            }

            $updated = $locked->refresh();
            if ((int) $oldDepartment !== (int) $departmentId) {
                $this->routing->detect($updated, $oldRoutingContext, $actor, 'department_assignment_changed', 'Ticket department assignment changed.');
            }

            return $updated;
        });
    }
}
