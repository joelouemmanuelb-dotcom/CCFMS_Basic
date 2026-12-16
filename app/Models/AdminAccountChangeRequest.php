<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminAccountChangeRequest extends Model
{
    public const CATEGORY = 'identity_department';

    public const ALLOWED_FIELDS = ['employee_id', 'name', 'username', 'email', 'department_id'];

    protected $fillable = [
        'target_user_id', 'requester_id', 'reviewer_id', 'category', 'before_values',
        'requested_values', 'reason', 'status', 'reviewed_at', 'review_explanation',
    ];

    protected function casts(): array
    {
        return [
            'before_values' => 'array',
            'requested_values' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
