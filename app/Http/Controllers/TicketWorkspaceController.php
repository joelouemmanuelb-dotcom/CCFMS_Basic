<?php

namespace App\Http\Controllers;

use App\Enums\StaffRole;
use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketRoutingWarning;
use App\Models\TicketTransfer;
use App\Models\User;
use App\Services\TicketAccessService;
use App\Services\TicketAssignmentService;
use App\Services\TicketAuthorization;
use App\Services\TicketClassificationService;
use App\Services\TicketFollowUpService;
use App\Services\TicketLifecycleService;
use App\Services\TicketPriorityService;
use App\Services\TicketRoutingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TicketWorkspaceController extends Controller
{
    public function classification(Request $request, Ticket $ticket, TicketClassificationService $service): RedirectResponse
    {
        abort_unless($request->user()->can('view', $ticket), 404);
        $data = $request->validate(['category' => ['required', Rule::enum(TicketCategory::class)], 'subcategory' => ['nullable', 'string', 'max:100']]);
        $service->update($request->user(), $ticket, $data['category'], $data['subcategory'] ?? null);

        return back()->with('status', 'Ticket classification updated.');
    }

    public function historical(Request $request, TicketAuthorization $authorization): Response
    {
        Gate::authorize('viewAny', Ticket::class);
        $tickets = $authorization->visibleTicketsQuery($request->user())->whereNotNull('archived_at')
            ->with(['assignedDepartment:id,name'])->latest('archived_at')->paginate(20);

        return response()->view('tickets.historical-index', compact('tickets'))->header('Cache-Control', 'no-store, private');
    }

    public function index(Request $request, TicketAuthorization $authorization): Response
    {
        Gate::authorize('viewAny', Ticket::class);
        $query = $authorization->visibleTicketsQuery($request->user())->whereNull('archived_at')->with(['assignedDepartment:id,name', 'assignedStaff:id,name'])->latest('created_at');
        if ($request->filled('q')) {
            $query->where('public_reference', 'like', '%'.addcslashes($request->string('q')->toString(), '%_\\').'%');
        }
        if ($request->filled('status') && in_array($request->input('status'), array_column(TicketStatus::cases(), 'value'), true)) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('priority') && in_array($request->input('priority'), array_column(TicketPriority::cases(), 'value'), true)) {
            $query->where('priority', $request->input('priority'));
        }
        if ($request->filled('department_id') && ctype_digit((string) $request->input('department_id'))) {
            $query->where('assigned_department_id', (int) $request->input('department_id'));
        }
        if ($request->filled('assignee_id') && ctype_digit((string) $request->input('assignee_id'))) {
            $query->where('assigned_staff_id', (int) $request->input('assignee_id'));
        }

        return response()->view('tickets.workspace-index', [
            'tickets' => $query->paginate(20)->withQueryString(),
            'statuses' => TicketStatus::cases(), 'priorities' => TicketPriority::cases(),
            'departments' => Department::availableForStaffAssignment()->orderBy('name')->get(['id', 'name']),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request, Ticket $ticket): Response
    {
        abort_unless($request->user()->can('view', $ticket), 404);
        $ticket->load(['assignedDepartment:id,name', 'assignedStaff:id,name', 'previousTicket:id,public_reference,status,created_at', 'events.actor:id,name']);
        $previousTicket = $ticket->previousTicket;
        if ($previousTicket !== null && ! $request->user()->can('view', $previousTicket)) {
            $ticket->setRelation('previousTicket', null);
        }
        foreach ($ticket->events as $event) {
            $displayDetails = $event->safeDetails();
            unset($displayDetails['previous_ticket_id'], $displayDetails['follow_up_ticket_id']);
            $event->setAttribute('display_safe_details', $displayDetails);
        }
        $eligibleDepartments = Department::availableForStaffAssignment()->orderBy('name')->get(['id', 'name']);
        $eligibleStaffQuery = User::query()->where('role', StaffRole::DepartmentStaff->value)->where('is_active', true);
        if ($request->user()->role === StaffRole::DepartmentStaff) {
            $eligibleStaffQuery->where('department_id', $request->user()->department_id);
        }
        $canViewResolutionReports = $request->user()->can('viewResolutionReports', $ticket);
        $canManageResolutionReports = $request->user()->can('manageResolutionReports', $ticket);
        $routingWarnings = TicketRoutingWarning::query()->where('ticket_id', $ticket->id)->where('state', 'pending')->get();

        return response()->view('tickets.workspace-show', [
            'ticket' => $ticket,
            'eligibleDepartments' => $eligibleDepartments,
            'eligibleStaff' => $eligibleStaffQuery->orderBy('name')->get(['id', 'name']),
            'canViewResolutionReports' => $canViewResolutionReports,
            'canManageResolutionReports' => $canManageResolutionReports,
            'canTransferDepartment' => app(TicketAuthorization::class)->canTransferDepartment($request->user(), $ticket),
            'routingWarnings' => $routingWarnings,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function transition(Request $request, Ticket $ticket, TicketLifecycleService $service): RedirectResponse
    {
        Gate::authorize('lifecycle', $ticket);
        $data = $request->validate(['status' => ['required', Rule::enum(TicketStatus::class)]]);
        $service->transition($request->user(), $ticket, TicketStatus::from($data['status']));

        return back()->with('status', 'Ticket status updated.');
    }

    public function assign(Request $request, Ticket $ticket, TicketAssignmentService $service, TicketRoutingService $routing): RedirectResponse
    {
        Gate::authorize('assignment', $ticket);
        $data = $request->validate([
            'assigned_department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('is_active', true)],
            'assigned_staff_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)->where('role', 'department_staff')],
        ]);
        $service->assign($request->user(), $ticket, isset($data['assigned_department_id']) ? (int) $data['assigned_department_id'] : null, isset($data['assigned_staff_id']) ? (int) $data['assigned_staff_id'] : null);
        $routing->detect($ticket->refresh());

        return back()->with('status', 'Ticket assignment updated.');
    }

    public function priority(Request $request, Ticket $ticket, TicketPriorityService $service): RedirectResponse
    {
        Gate::authorize('priority', $ticket);
        $data = $request->validate(['priority' => ['required', Rule::enum(TicketPriority::class)]]);
        $service->change($request->user(), $ticket, TicketPriority::from($data['priority']));

        return back()->with('status', 'Ticket priority updated.');
    }

    public function transfer(Request $request, Ticket $ticket, TicketRoutingService $service): RedirectResponse
    {
        $data = $request->validate(['department_id' => ['required', 'integer', Rule::exists('departments', 'id')], 'assigned_staff_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)->where('role', StaffRole::DepartmentStaff->value)], 'reason' => ['required', 'string', 'min:8', 'max:2000']]);
        $service->transfer($request->user(), $ticket, (int) $data['department_id'], $data['reason'], isset($data['assigned_staff_id']) ? (int) $data['assigned_staff_id'] : null);

        return back()->with('status', 'Ticket transferred to the selected department.');
    }

    public function reviewRoutingWarning(Request $request, TicketRoutingWarning $warning, TicketRoutingService $service): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['validate', 'dismiss'])], 'reason' => ['required', 'string', 'min:8', 'max:2000']]);
        $service->review($request->user(), $warning, $data['reason'], $data['decision']);

        return back()->with('status', 'Routing warning decision recorded.');
    }

    public function outgoingTransfers(Request $request, TicketAuthorization $authorization): Response
    {
        $query = TicketTransfer::query()->with(['fromDepartment', 'toDepartment', 'actor', 'ticket']);
        $user = $request->user();
        abort_unless($authorization->canViewQueue($user), 403);
        if (! in_array($user->role, [StaffRole::Admin, StaffRole::SuperAdmin], true)) {
            $query->where('from_department_id', $user->department_id);
        }

        return response()->view('tickets.transfers', ['transfers' => $query->latest('transferred_at')->paginate(20), 'direction' => 'Outgoing']);
    }

    public function incomingTransfers(Request $request, TicketAuthorization $authorization): Response
    {
        $query = TicketTransfer::query()->with(['fromDepartment', 'toDepartment', 'actor', 'ticket']);
        $user = $request->user();
        abort_unless($authorization->canViewQueue($user), 403);
        if (! in_array($user->role, [StaffRole::Admin, StaffRole::SuperAdmin], true)) {
            $query->where('to_department_id', $user->department_id);
        }

        return response()->view('tickets.transfers', ['transfers' => $query->latest('transferred_at')->paginate(20), 'direction' => 'Incoming']);
    }

    public function followUp(Request $request, Ticket $ticket, TicketFollowUpService $service): RedirectResponse
    {
        Gate::authorize('followUp', $ticket);
        $data = $this->validatedFollowUp($request, $ticket);
        $service->createStaff($request->user(), $ticket, $data, $data['follow_up_is_unresolved'] ?? null);

        return redirect()->route('tickets.show', $ticket)->with('status', 'Linked follow-up ticket created.');
    }

    public function customerFollowUpForm(Request $request, string $reference, TicketAccessService $accessService): Response
    {
        $ticket = Ticket::query()->where('public_reference', $reference)->firstOrFail();
        abort_if($accessService->ticketForSessionGrant($request, $ticket) === null, 404);

        return response()->view('tickets.customer-follow-up', ['ticket' => $ticket])->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function customerFollowUp(Request $request, string $reference, TicketAccessService $accessService, TicketFollowUpService $service): Response
    {
        $ticket = Ticket::query()->where('public_reference', $reference)->firstOrFail();
        abort_if($accessService->ticketForSessionGrant($request, $ticket) === null, 404);
        $data = $this->validatedFollowUp($request, $ticket);
        [$followUp, $rawToken] = DB::transaction(function () use ($request, $ticket, $data, $service, $accessService): array {
            $followUp = $service->createCustomer($request, $ticket, $data, $data['follow_up_is_unresolved'] ?? null);

            return [$followUp, $accessService->issue($followUp)];
        });

        return response()->view('tickets.follow-up-submitted', [
            'ticket' => $followUp,
            'accessUrl' => route('ticket.access.confirm', ['token' => $rawToken]),
        ])->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    private function validatedFollowUp(Request $request, Ticket $ticket): array
    {
        $requiresAnswer = in_array($ticket->status, [TicketStatus::Resolved, TicketStatus::Closed], true);
        $rules = [
            'customer_name' => ['required', 'string', 'max:160'], 'subject' => ['required', 'string', 'max:200'],
            'customer_description' => ['required', 'string', 'max:10000'], 'category' => ['required', Rule::enum(TicketCategory::class)],
            'customer_email' => ['nullable', 'email', 'max:254'], 'customer_phone' => ['nullable', 'string', 'max:40', 'regex:/^[+0-9().\\-\\s]+$/'],
            'follow_up_is_unresolved' => [$requiresAnswer ? 'required' : 'prohibited', 'boolean'],
            'customer_selected_department_id' => ['prohibited'],
        ];
        if (! $request->user()) {
            $rules['privacy_acknowledged'] = ['accepted'];
        }
        $data = $request->validate($rules);
        if (empty($data['customer_email']) && empty($data['customer_phone'])) {
            throw ValidationException::withMessages(['customer_email' => 'Provide an email address or a phone number.']);
        }
        if (array_key_exists('follow_up_is_unresolved', $data)) {
            $data['follow_up_is_unresolved'] = filter_var($data['follow_up_is_unresolved'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        }

        return $data;
    }
}
