<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\TicketAccessToken;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TicketAccessService
{
    public const SESSION_KEY = 'ticket_customer_access';

    public function __construct(
        private TicketAuthorization $authorization,
        private SystemHistoryWriter $historyWriter,
    ) {}

    public function issue(Ticket $ticket, ?User $issuer = null): string
    {
        if ($issuer !== null && ! $this->authorization->canManageAccessLinks($issuer)) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($ticket, $issuer): string {
            $lockedTicket = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());
            $revokedCount = $lockedTicket->accessTokens()->whereNull('revoked_at')->update([
                'revoked_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);

            $rawToken = bin2hex(random_bytes(32));
            $accessToken = new TicketAccessToken;
            $accessToken->forceFill([
                'ticket_id' => $lockedTicket->id,
                'issued_by_user_id' => $issuer?->id,
                'token_hash' => hash('sha256', $rawToken),
                'expires_at' => now('UTC')->addDays(90),
            ])->save();
            $this->historyWriter->recordTicketAccessLinkIssued(
                $accessToken,
                $issuer,
                $revokedCount > 0 ? 'replaced' : 'issued',
            );

            return $rawToken;
        });
    }

    public function confirm(string $rawToken, Request $request): ?Ticket
    {
        $accessToken = $this->validToken($rawToken);
        if ($accessToken === null) {
            return null;
        }

        $grants = $request->session()->get(self::SESSION_KEY, []);
        $grants[(string) $accessToken->ticket_id] = [
            'token_id' => (int) $accessToken->id,
            'token_hash' => $accessToken->token_hash,
        ];
        $request->session()->put(self::SESSION_KEY, $grants);
        $request->session()->regenerate();

        return $accessToken->ticket;
    }

    public function validToken(string $rawToken): ?TicketAccessToken
    {
        if (preg_match('/\A[a-f0-9]{64}\z/i', $rawToken) !== 1) {
            return null;
        }

        $presentedHash = hash('sha256', $rawToken);
        $accessToken = TicketAccessToken::query()->with('ticket')
            ->where('token_hash', $presentedHash)
            ->first();

        if ($accessToken === null
            || ! hash_equals($accessToken->token_hash, $presentedHash)
            || $accessToken->revoked_at !== null
            || ! $accessToken->expires_at->isFuture()
            || ($accessToken->ticket?->customer_access_expires_at !== null && ! $accessToken->ticket->customer_access_expires_at->isFuture())) {
            return null;
        }

        return $accessToken;
    }

    public function ticketForSessionGrant(Request $request, Ticket $ticket): ?Ticket
    {
        $grants = $request->session()->get(self::SESSION_KEY, []);
        $grant = $grants[(string) $ticket->getKey()] ?? null;
        if (! is_array($grant)
            || ! is_int($grant['token_id'] ?? null)
            || ! is_string($grant['token_hash'] ?? null)) {
            return null;
        }

        $accessToken = TicketAccessToken::query()->with('ticket')
            ->whereKey($grant['token_id'])
            ->where('ticket_id', $ticket->getKey())
            ->first();

        if ($accessToken === null
            || ! hash_equals($accessToken->token_hash, $grant['token_hash'])
            || $accessToken->revoked_at !== null
            || ! $accessToken->expires_at->isFuture()
            || ($accessToken->ticket?->customer_access_expires_at !== null && ! $accessToken->ticket->customer_access_expires_at->isFuture())) {
            unset($grants[(string) $ticket->getKey()]);
            $request->session()->put(self::SESSION_KEY, $grants);

            return null;
        }

        return $accessToken->ticket;
    }

    public function accessibleTickets(Request $request): array
    {
        $tickets = [];
        foreach ($request->session()->get(self::SESSION_KEY, []) as $ticketId => $grant) {
            if (! is_numeric($ticketId) || ! is_array($grant)) {
                continue;
            }

            $ticket = Ticket::query()->find((int) $ticketId);
            if ($ticket !== null && $this->ticketForSessionGrant($request, $ticket) !== null) {
                $tickets[] = $ticket;
            }
        }

        return $tickets;
    }

    public function newSubmissionKey(): string
    {
        return Str::random(64);
    }
}
