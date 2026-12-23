<?php

namespace App\Models;

use App\Enums\TicketCrPermission;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

#[Fillable(['ticket_id', 'recipient_user_id', 'permission', 'issued_by_user_id', 'issued_at', 'expires_at', 'issuance_reason', 'revoked_at', 'revoked_by_user_id', 'revocation_reason'])]
class TicketCrPermissionGrant extends Model
{
    protected function casts(): array
    {
        return ['permission' => TicketCrPermission::class, 'issued_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $grant): void {
            foreach (['ticket_id', 'recipient_user_id', 'permission', 'issued_by_user_id', 'issued_at', 'issuance_reason'] as $field) {
                if ($grant->isDirty($field)) {
                    throw new LogicException('Ticket CR grant identity and issuance fields are immutable.');
                }
            }
        });
        static::deleting(fn (): never => throw new LogicException('Ticket CR grants are historical records and cannot be deleted.'));
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_user_id');
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by_user_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(TicketCrPermissionGrantEvent::class);
    }
}
