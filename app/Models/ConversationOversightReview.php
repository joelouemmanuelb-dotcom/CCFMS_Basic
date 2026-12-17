<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ConversationOversightReview extends Model
{
    public $timestamps = false;
    protected $guarded = ['id'];
    protected function casts(): array { return ['reviewed_at' => 'immutable_datetime']; }
    protected static function booted(): void { static::updating(fn () => throw new LogicException('Oversight reviews are append-only.')); static::deleting(fn () => throw new LogicException('Oversight reviews are append-only.')); }
    public function conversation(): BelongsTo { return $this->belongsTo(Conversation::class); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewer_id'); }
}
