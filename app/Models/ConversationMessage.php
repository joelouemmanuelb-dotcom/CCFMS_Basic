<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ConversationMessage extends Model
{
    protected $guarded = ['id'];
    protected static function booted(): void { static::updating(fn () => throw new LogicException('Conversation messages are immutable.')); static::deleting(fn () => throw new LogicException('Conversation messages are preserved.')); }
    public function conversation(): BelongsTo { return $this->belongsTo(Conversation::class); }
    public function sender(): BelongsTo { return $this->belongsTo(User::class, 'sender_id'); }
}
