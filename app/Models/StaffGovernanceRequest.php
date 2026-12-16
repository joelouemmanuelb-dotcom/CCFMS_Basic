<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffGovernanceRequest extends Model
{
    protected $fillable = ['target_user_id', 'type', 'requester_id', 'reason', 'status', 'reviewer_id', 'reviewed_at', 'review_explanation'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function target(): BelongsTo { return $this->belongsTo(User::class, 'target_user_id'); }
    public function requester(): BelongsTo { return $this->belongsTo(User::class, 'requester_id'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewer_id'); }
}
