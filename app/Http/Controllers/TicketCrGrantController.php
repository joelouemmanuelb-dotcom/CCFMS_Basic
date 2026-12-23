<?php

namespace App\Http\Controllers;

use App\Enums\TicketCrPermission;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketCrPermissionGrant;
use App\Models\User;
use App\Services\TicketAuthorization;
use App\Services\TicketCrGrantService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TicketCrGrantController extends Controller
{
    public function index(Request $request, Ticket $ticket, TicketAuthorization $authorization): View
    {
        abort_unless($authorization->canAdministerCrGrants($request->user(), $ticket), 403);
        $eligibleCr = User::query()->where('is_active', true)->where('role', 'cr')->where('department_id', Department::customerRelations()?->id)->orderBy('name')->get(['id', 'name', 'email']);
        $grants = $ticket->crPermissionGrants()->with(['recipient:id,name', 'issuer:id,name', 'revoker:id,name'])->latest('issued_at')->get();

        return view('tickets.cr-grants', compact('ticket', 'eligibleCr', 'grants'));
    }

    public function store(Request $request, Ticket $ticket, TicketAuthorization $authorization, TicketCrGrantService $service): RedirectResponse
    {
        abort_unless($authorization->canAdministerCrGrants($request->user(), $ticket), 403);
        $data = $request->validate([
            'recipient_user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)->where('role', 'cr')->where('department_id', Department::customerRelations()?->id)],
            'permissions' => ['required', 'array', 'min:1'], 'permissions.*' => ['required', Rule::enum(TicketCrPermission::class), 'distinct'],
            'expires_at' => ['nullable', 'date', 'after:now'], 'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $permissions = array_map(fn (string $value) => TicketCrPermission::from($value), $data['permissions']);
        $service->issue($request->user(), $ticket, User::findOrFail($data['recipient_user_id']), $permissions, isset($data['expires_at']) ? new \DateTimeImmutable($data['expires_at']) : null, $data['reason'] ?? null);

        return back()->with('status', 'Ticket-specific CR permissions issued.');
    }

    public function revoke(Request $request, Ticket $ticket, TicketCrPermissionGrant $grant, TicketAuthorization $authorization, TicketCrGrantService $service): RedirectResponse
    {
        abort_unless((int) $grant->ticket_id === (int) $ticket->id, 404);
        abort_unless($authorization->canAdministerCrGrants($request->user(), $ticket), 403);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $service->revoke($request->user(), $grant, $data['reason'] ?? null);

        return back()->with('status', 'Ticket permission revoked.');
    }

    public function revokeAll(Request $request, Ticket $ticket, User $recipient, TicketAuthorization $authorization, TicketCrGrantService $service): RedirectResponse
    {
        abort_unless($authorization->canAdministerCrGrants($request->user(), $ticket), 403);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $service->revokeAll($request->user(), $ticket, $recipient, $data['reason'] ?? null);

        return back()->with('status', 'Active ticket permissions revoked.');
    }

    public function extend(Request $request, Ticket $ticket, TicketCrPermissionGrant $grant, TicketAuthorization $authorization, TicketCrGrantService $service): RedirectResponse
    {
        abort_unless((int) $grant->ticket_id === (int) $ticket->id, 404);
        abort_unless($authorization->canAdministerCrGrants($request->user(), $ticket), 403);
        $data = $request->validate(['expires_at' => ['required', 'date', 'after:now']]);
        $service->extend($request->user(), $grant, new \DateTimeImmutable($data['expires_at']));

        return back()->with('status', 'Ticket permission expiry extended.');
    }
}
