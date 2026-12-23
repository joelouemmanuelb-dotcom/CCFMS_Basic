<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['issued_by_user_id', 'expires_at', 'revoked_at'])]
#[Hidden(['token_hash'])]
class TicketAccessToken extends Model
{
    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_user_id');
    }

    protected static function booted(): void
    {
        static::updating(function (TicketAccessToken $token): void {
            if ($token->isDirty(['ticket_id', 'token_hash', 'issued_by_user_id', 'expires_at'])) {
                throw new \LogicException('Ticket access token credentials are immutable after issuance.');
            }
        });
    }
}
