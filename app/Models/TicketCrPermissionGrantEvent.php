<?php

namespace App\Models;

use App\Enums\TicketCrPermission;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable(['ticket_cr_permission_grant_id', 'ticket_id', 'recipient_user_id', 'actor_user_id', 'event_type', 'permission', 'occurred_at', 'safe_details'])]
class TicketCrPermissionGrantEvent extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['permission' => TicketCrPermission::class, 'occurred_at' => 'immutable_datetime', 'safe_details' => 'array'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $event): void {
            $event->created_at ??= now('UTC');
        });
        static::updating(fn (): never => throw new LogicException('Ticket CR grant events are append-only.'));
        static::deleting(fn (): never => throw new LogicException('Ticket CR grant events are append-only.'));
    }

    public function grant(): BelongsTo
    {
        return $this->belongsTo(TicketCrPermissionGrant::class, 'ticket_cr_permission_grant_id');
    }
}
