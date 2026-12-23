<?php

namespace App\Models;

use App\Enums\TicketActorType;
use App\Enums\TicketEventType;
use Database\Factories\TicketEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable(['ticket_id', 'event_type', 'actor_type', 'actor_user_id', 'department_id', 'occurred_at'])]
class TicketEvent extends Model
{
    /** @use HasFactory<TicketEventFactory> */
    use HasFactory;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'event_type' => TicketEventType::class,
            'actor_type' => TicketActorType::class,
            'occurred_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'safe_details' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (TicketEvent $event): void {
            $event->created_at ??= now('UTC');
        });
        static::updating(fn (): never => throw new LogicException('Ticket events are append-only.'));
        static::deleting(fn (): never => throw new LogicException('Ticket events are append-only.'));
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function safeDetails(): array
    {
        return (array) $this->getAttribute('safe_details');
    }
}
