<?php

namespace App\Models;

use App\Enums\TicketCategory;
use App\Enums\TicketIntakeChannel;
use App\Enums\TicketIntakeSource;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Str;

#[Fillable([
    'category', 'subcategory', 'priority', 'customer_name', 'subject', 'customer_email', 'customer_phone',
    'customer_description', 'customer_selected_department_id', 'customer_selected_department_name',
    'customer_selected_department_code',
])]
#[Hidden(['customer_name', 'subject', 'customer_email', 'customer_phone', 'customer_description', 'encoded_by_snapshot', 'public_submission_key_hash'])]
class Ticket extends Model
{
    /** @use HasFactory<TicketFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Ticket $ticket): void {
            if (blank($ticket->public_reference)) {
                $ticket->public_reference = self::generatePublicReference();
            }

            $ticket->intake_source ??= TicketIntakeSource::CustomerSubmitted;
            $ticket->intake_channel ??= $ticket->intake_source === TicketIntakeSource::StaffEncoded
                ? TicketIntakeChannel::StaffEncoded
                : TicketIntakeChannel::PublicWeb;
            $ticket->status ??= TicketStatus::Submitted;
            $ticket->submitted_at ??= now('UTC');
        });
    }

    public static function generatePublicReference(): string
    {
        do {
            $reference = 'CCF-'.Str::upper(bin2hex(random_bytes(16)));
        } while (self::query()->where('public_reference', $reference)->exists());

        return $reference;
    }

    protected function casts(): array
    {
        return [
            'category' => TicketCategory::class,
            'priority' => TicketPriority::class,
            'intake_source' => TicketIntakeSource::class,
            'intake_channel' => TicketIntakeChannel::class,
            'encoded_by_snapshot' => 'array',
            'privacy_acknowledged_at' => 'immutable_datetime',
            'status' => TicketStatus::class,
            'customer_name' => 'encrypted',
            'subject' => 'encrypted',
            'customer_email' => 'encrypted',
            'customer_phone' => 'encrypted',
            'customer_description' => 'encrypted',
            'submitted_at' => 'immutable_datetime',
            'first_response_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'done_confirmed_at' => 'immutable_datetime',
            'customer_access_expires_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
            'follow_up_is_unresolved' => 'boolean',
        ];
    }

    public function selectedDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'customer_selected_department_id');
    }

    public function assignedDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'assigned_department_id');
    }

    public function assignedStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_staff_id');
    }

    public function encoder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'encoded_by_user_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(TicketEvent::class)->orderBy('occurred_at')->orderBy('id');
    }

    public function accessTokens(): HasMany
    {
        return $this->hasMany(TicketAccessToken::class);
    }

    public function crPermissionGrants(): HasMany
    {
        return $this->hasMany(TicketCrPermissionGrant::class);
    }

    public function resolutionReports(): HasMany
    {
        return $this->hasMany(ResolutionReport::class)->orderByDesc('version_number');
    }

    public function resolutionVerifications(): HasManyThrough
    {
        return $this->hasManyThrough(ResolutionVerification::class, ResolutionReport::class)
            ->orderBy('decided_at')->orderBy('id');
    }

    public function previousTicket(): BelongsTo
    {
        return $this->belongsTo(self::class, 'follow_up_of_ticket_id');
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(self::class, 'follow_up_of_ticket_id');
    }
}
