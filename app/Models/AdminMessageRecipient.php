<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['admin_message_id', 'user_id', 'read_at', 'acknowledged_at', 'archived_at'])]
class AdminMessageRecipient extends Model
{
    protected function casts(): array { return ['read_at' => 'datetime', 'acknowledged_at' => 'datetime', 'archived_at' => 'datetime']; }
    public function message(): BelongsTo { return $this->belongsTo(AdminMessage::class, 'admin_message_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
