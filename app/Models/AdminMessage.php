<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['sender_id', 'subject', 'body', 'priority', 'is_announcement', 'requires_acknowledgment'])]
class AdminMessage extends Model
{
    protected function casts(): array { return ['is_announcement' => 'boolean', 'requires_acknowledgment' => 'boolean']; }

    public function sender(): BelongsTo { return $this->belongsTo(User::class, 'sender_id'); }
    public function recipients(): HasMany { return $this->hasMany(AdminMessageRecipient::class); }
}
