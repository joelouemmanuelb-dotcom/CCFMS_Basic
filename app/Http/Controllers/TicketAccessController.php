<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Services\TicketAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class TicketAccessController extends Controller
{
    public function confirm(string $token): Response
    {
        return response()->view('tickets.access-confirm', ['token' => $token])
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function storeConfirmation(Request $request, string $token, TicketAccessService $accessService): Response|RedirectResponse
    {
        $ticket = $accessService->confirm($token, $request);
        if ($ticket === null) {
            return response()->view('tickets.access-invalid', [], 404)
                ->header('Cache-Control', 'no-store, private')
                ->header('Referrer-Policy', 'no-referrer');
        }

        return redirect()->route('customer-tickets.show', ['reference' => $ticket->public_reference]);
    }

    public function index(Request $request, TicketAccessService $accessService): Response
    {
        return response()->view('tickets.customer-index', ['tickets' => $accessService->accessibleTickets($request)])
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function show(Request $request, string $reference, TicketAccessService $accessService): Response
    {
        $ticket = Ticket::query()->where('public_reference', $reference)->first();
        abort_if($ticket === null, 404);
        $authorizedTicket = $accessService->ticketForSessionGrant($request, $ticket);
        abort_if($authorizedTicket === null, 404);
        $authorizedTicket->load(['previousTicket:id,public_reference']);

        return response()->view('tickets.customer-show', ['ticket' => $authorizedTicket])
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function issue(Request $request, Ticket $ticket, TicketAccessService $accessService): Response
    {
        Gate::authorize('manageAccessLinks', Ticket::class);
        $rawToken = $accessService->issue($ticket, $request->user());

        return response()->view('tickets.access-issued', [
            'ticket' => $ticket,
            'accessUrl' => route('ticket.access.confirm', ['token' => $rawToken]),
        ])->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
