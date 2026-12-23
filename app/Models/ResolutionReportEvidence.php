<?php

namespace App\Models;

use Database\Factories\ResolutionReportEvidenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable(['resolution_report_id', 'uploader_user_id', 'storage_path', 'checksum_sha256', 'mime_type', 'file_extension', 'byte_size', 'uploaded_at'])]
#[Hidden(['storage_path', 'checksum_sha256'])]
class ResolutionReportEvidence extends Model
{
    /** @use HasFactory<ResolutionReportEvidenceFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['uploaded_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Resolution report evidence records are immutable.'));
        static::deleting(fn (): never => throw new LogicException('Resolution report evidence records are immutable.'));
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(ResolutionReport::class, 'resolution_report_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploader_user_id');
    }

    public function hasSafePrivatePath(): bool
    {
        $report = $this->report;
        if ($report === null) {
            return false;
        }

        $prefix = 'ticket-evidence/'.$report->ticket_id.'/'.$report->id.'/';
        if (! str_starts_with($this->storage_path, $prefix)) {
            return false;
        }

        $extension = preg_quote($this->file_extension, '/');

        return preg_match('/\\A'.preg_quote($prefix, '/').'[a-f0-9-]{36}\\.'.$extension.'\\z/', $this->storage_path) === 1
            && in_array($this->file_extension, config('ticket-evidence.allowed_extensions', []), true);
    }
}
