<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class Conversation extends Model
{
    protected $guarded = ['id'];
    protected function casts(): array { return ['participant_one_snapshot' => 'array', 'participant_two_snapshot' => 'array', 'is_archived' => 'boolean', 'is_restricted' => 'boolean', 'state_changed_at' => 'immutable_datetime']; }
    protected static function booted(): void { static::deleting(fn () => throw new LogicException('Conversations are preserved.')); }
    public function messages(): HasMany { return $this->hasMany(ConversationMessage::class); }
    public function participantOne(): BelongsTo { return $this->belongsTo(User::class, 'participant_one_id'); }
    public function participantTwo(): BelongsTo { return $this->belongsTo(User::class, 'participant_two_id'); }
    public function oversightReviews(): HasMany { return $this->hasMany(ConversationOversightReview::class); }
}
