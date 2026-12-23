<?php

namespace App\Http\Controllers;

use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Http\Requests\StoreStaffTicketRequest;
use App\Models\Department;
use App\Models\Ticket;
use App\Services\TicketIntakeService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StaffTicketController extends Controller
{
    public function create(Request $request): View
    {
        abort_unless($request->user()->can('create', Ticket::class), 403);
        $departments = Department::availableForStaffAssignment()->orderBy('name')->get();

        if ($request->user()->role->value === 'department_staff') {
            $departments = $departments->where('id', (int) $request->user()->department_id)->values();
        }

        return view('tickets.staff-create', [
            'departments' => $departments,
            'categories' => TicketCategory::cases(),
            'priorities' => TicketPriority::cases(),
        ]);
    }

    public function store(StoreStaffTicketRequest $request, TicketIntakeService $intakeService): View
    {
        $department = Department::availableForStaffAssignment()->whereKey($request->integer('customer_selected_department_id'))
            ->firstOrFail();
        abort_unless($request->user()->role->value !== 'department_staff'
            || (int) $request->user()->department_id === (int) $department->id, 403);

        $ticket = $intakeService->submitStaff(
            $request->safe()->only(['customer_name', 'subject', 'customer_description', 'category', 'priority', 'customer_email', 'customer_phone']),
            $department,
            $request->user(),
        );

        return view('tickets.staff-submitted', [
            'ticket' => $ticket,
            'canManageAccessLinks' => $request->user()->can('manageAccessLinks', Ticket::class),
        ]);
    }
}
