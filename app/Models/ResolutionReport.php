<?php

namespace App\Models;

use App\Enums\ResolutionReportState;
use Database\Factories\ResolutionReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

#[Fillable(['ticket_id', 'version_number', 'submitted_by_user_id', 'report_content', 'state', 'character_count', 'submitted_at'])]
#[Hidden(['report_content'])]
class ResolutionReport extends Model
{
    /** @use HasFactory<ResolutionReportFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'report_content' => 'encrypted',
            'state' => ResolutionReportState::class,
            'submitted_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Resolution reports are append-only revisions.'));
        static::deleting(fn (): never => throw new LogicException('Resolution reports are append-only revisions.'));
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(ResolutionReportEvidence::class)->orderBy('uploaded_at')->orderBy('id');
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(ResolutionVerification::class)->orderBy('decision_sequence')->orderBy('id');
    }
}
