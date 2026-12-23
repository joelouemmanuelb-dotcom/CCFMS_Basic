<?php

namespace App\Models;

use App\Enums\ResolutionDecision;
use Database\Factories\ResolutionVerificationFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Hidden(['decision_reason'])]
class ResolutionVerification extends Model
{
    /** @use HasFactory<ResolutionVerificationFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'decision' => ResolutionDecision::class,
            'decision_reason' => 'encrypted',
            'reopened_event_count' => 'integer',
            'decided_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Resolution verification decisions are append-only.'));
        static::deleting(fn (): never => throw new LogicException('Resolution verification decisions are append-only.'));
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(ResolutionReport::class, 'resolution_report_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verifier_user_id');
    }
}
