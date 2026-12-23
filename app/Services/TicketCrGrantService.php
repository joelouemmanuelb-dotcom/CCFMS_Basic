<?php

namespace App\Services;

use App\Enums\StaffRole;
use App\Enums\TicketCrPermission;
use App\Models\Ticket;
use App\Models\TicketCrPermissionGrant;
use App\Models\TicketCrPermissionGrantEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TicketCrGrantService
{
    public function __construct(private TicketAuthorization $authorization) {}

    /** @param list<TicketCrPermission> $permissions */
    public function issue(User $actor, Ticket $ticket, User $recipient, array $permissions, ?\DateTimeInterface $expiresAt, ?string $reason): array
    {
        return DB::transaction(function () use ($actor, $ticket, $recipient, $permissions, $expiresAt, $reason): array {
            $lockedTicket = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            $this->authorizeIssuer($actor, $lockedTicket);
            $freshRecipient = User::query()->lockForUpdate()->findOrFail($recipient->id);
            abort_unless($this->authorization->isEligibleCrRecipient($freshRecipient), 422, 'Recipient must be active CR staff in the canonical Customer Relations department.');
            abort_if($permissions === [], 422, 'Select at least one permission.');

            $this->expireOldRows($lockedTicket, $freshRecipient);
            $created = [];
            foreach (collect($permissions)->unique(fn (TicketCrPermission $permission) => $permission->value) as $permission) {
                abort_if(TicketCrPermissionGrant::query()->where('ticket_id', $lockedTicket->id)
                    ->where('recipient_user_id', $freshRecipient->id)->where('permission', $permission->value)
                    ->whereNull('revoked_at')->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now('UTC')))->exists(), 409, 'This ticket permission is already active.');
                $grant = TicketCrPermissionGrant::create([
                    'ticket_id' => $lockedTicket->id,
                    'recipient_user_id' => $freshRecipient->id,
                    'permission' => $permission->value,
                    'issued_by_user_id' => $actor->id,
                    'issued_at' => now('UTC'),
                    'expires_at' => $expiresAt,
                    'issuance_reason' => $reason,
                ]);
                $this->event($grant, $actor, 'issued', ['expires_at' => $expiresAt?->format(DATE_ATOM)]);
                $created[] = $grant;
            }

            return $created;
        });
    }

    public function revoke(User $actor, TicketCrPermissionGrant $grant, ?string $reason): TicketCrPermissionGrant
    {
        return DB::transaction(function () use ($actor, $grant, $reason): TicketCrPermissionGrant {
            $locked = TicketCrPermissionGrant::query()->lockForUpdate()->findOrFail($grant->id);
            $ticket = Ticket::query()->lockForUpdate()->findOrFail($locked->ticket_id);
            $this->authorizeIssuer($actor, $ticket);
            abort_if($locked->revoked_at !== null, 409, 'Permission is already inactive.');
            $recipient = User::query()->findOrFail($locked->recipient_user_id);
            abort_unless($recipient->is_active, 409, 'Inactive recipients require Super Admin intervention.');
            $locked->update(['revoked_at' => now('UTC'), 'revoked_by_user_id' => $actor->id, 'revocation_reason' => $reason]);
            $this->event($locked, $actor, 'revoked');

            return $locked->refresh();
        });
    }

    public function revokeAll(User $actor, Ticket $ticket, User $recipient, ?string $reason): int
    {
        return DB::transaction(function () use ($actor, $ticket, $recipient, $reason): int {
            $lockedTicket = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            $this->authorizeIssuer($actor, $lockedTicket);
            abort_unless(User::query()->whereKey($recipient->id)->where('is_active', true)->exists(), 409, 'Inactive recipients require Super Admin intervention.');
            $grants = TicketCrPermissionGrant::query()->where('ticket_id', $lockedTicket->id)->where('recipient_user_id', $recipient->id)->whereNull('revoked_at')->lockForUpdate()->get();
            foreach ($grants as $grant) {
                if ($grant->expires_at !== null && $grant->expires_at->isPast()) {
                    $this->expireRow($grant);

                    continue;
                }
                $grant->update(['revoked_at' => now('UTC'), 'revoked_by_user_id' => $actor->id, 'revocation_reason' => $reason]);
                $this->event($grant, $actor, 'revoked');
            }

            return $grants->count();
        });
    }

    public function extend(User $actor, TicketCrPermissionGrant $grant, \DateTimeInterface $expiresAt): TicketCrPermissionGrant
    {
        return DB::transaction(function () use ($actor, $grant, $expiresAt): TicketCrPermissionGrant {
            $locked = TicketCrPermissionGrant::query()->lockForUpdate()->findOrFail($grant->id);
            $ticket = Ticket::query()->lockForUpdate()->findOrFail($locked->ticket_id);
            $this->authorizeIssuer($actor, $ticket);
            abort_if($locked->revoked_at !== null || ($locked->expires_at && $locked->expires_at->isPast()), 409, 'Only active permissions can be extended.');
            abort_if($locked->expires_at === null || $expiresAt <= $locked->expires_at, 422, 'New expiry must extend an existing finite expiry.');
            abort_unless(User::query()->whereKey($locked->recipient_user_id)->where('is_active', true)->exists(), 409, 'Inactive recipients require Super Admin intervention.');
            abort_unless($this->authorization->isEligibleCrRecipient(User::findOrFail($locked->recipient_user_id)), 409, 'Recipient is no longer eligible CR staff.');
            $old = $locked->expires_at->format(DATE_ATOM);
            $locked->update(['expires_at' => $expiresAt]);
            $this->event($locked, $actor, 'extended', ['previous_expires_at' => $old, 'expires_at' => $expiresAt->format(DATE_ATOM)]);

            return $locked->refresh();
        });
    }

    private function authorizeIssuer(User $actor, Ticket $ticket): void
    {
        $fresh = User::query()->findOrFail($actor->id);
        abort_unless($this->authorization->canAdministerCrGrants($fresh, $ticket), 403);
        abort_unless(in_array($fresh->role, [StaffRole::Admin, StaffRole::SuperAdmin], true), 403);
    }

    private function expireOldRows(Ticket $ticket, User $recipient): void
    {
        $expired = TicketCrPermissionGrant::query()->where('ticket_id', $ticket->id)->where('recipient_user_id', $recipient->id)
            ->whereNull('revoked_at')->whereNotNull('expires_at')->where('expires_at', '<=', now('UTC'))->lockForUpdate()->get();
        foreach ($expired as $grant) {
            $this->expireRow($grant);
        }
    }

    private function expireRow(TicketCrPermissionGrant $grant): void
    {
        $grant->update(['revoked_at' => $grant->expires_at]);
        $this->event($grant, null, 'expired', ['expired_at' => $grant->expires_at->format(DATE_ATOM)]);
    }

    private function event(TicketCrPermissionGrant $grant, ?User $actor, string $type, array $details = []): void
    {
        TicketCrPermissionGrantEvent::create([
            'ticket_cr_permission_grant_id' => $grant->id,
            'ticket_id' => $grant->ticket_id,
            'recipient_user_id' => $grant->recipient_user_id,
            'actor_user_id' => $actor?->id,
            'event_type' => $type,
            'permission' => $grant->permission->value,
            'occurred_at' => now('UTC'),
            'safe_details' => $details ?: null,
        ]);
    }
}
