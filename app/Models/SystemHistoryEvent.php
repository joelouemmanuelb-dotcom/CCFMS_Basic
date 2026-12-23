<?php

namespace App\Models;

use App\Enums\StaffRole;
use App\Services\TicketAuthorization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class SystemHistoryEvent extends Model
{
    protected $fillable = [
        'event_type', 'event_domain', 'occurred_at', 'actor_user_id', 'actor_snapshot',
        'subject_user_id', 'subject_snapshot', 'department_id', 'department_snapshot',
        'previous_department_id', 'previous_department_snapshot', 'new_department_id',
        'new_department_snapshot', 'details', 'source_type', 'source_id', 'correlation_id',
        'deduplication_key', 'created_at',
    ];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'actor_snapshot' => 'array',
            'subject_snapshot' => 'array',
            'department_snapshot' => 'array',
            'previous_department_snapshot' => 'array',
            'new_department_snapshot' => 'array',
            'details' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('System history events are append-only.'));
        static::deleting(fn () => throw new LogicException('System history events are append-only.'));
    }

    public function scopeVisibleTo(Builder $query, User $viewer): Builder
    {
        $query->whereNotIn('event_type', ['staff.profile_updated', 'staff.password_changed']);

        if (! $viewer->is_active) {
            return $query->whereRaw('1 = 0');
        }

        if ($viewer->role === StaffRole::SuperAdmin) {
            return $query;
        }

        if ($viewer->role === StaffRole::Admin) {
            return $query
                ->whereNotIn('event_type', ['governance.recommended', 'governance.approved', 'governance.rejected', 'governance.admin_account_change_approved', 'governance.admin_account_change_rejected', 'governance.admin_account_change_stale'])
                ->where(function (Builder $query) use ($viewer): void {
                    $query->whereNotIn('event_type', ['governance.admin_account_change_requested'])
                        ->orWhere('actor_user_id', $viewer->id);
                });
        }

        if ($viewer->role === StaffRole::Cr) {
            $department = Department::customerRelations();
            if (! $department || (int) $viewer->department_id !== (int) $department->id) {
                return $query->whereRaw('1 = 0');
            }

            $canViewOrganizationTickets = app(TicketAuthorization::class)->canViewOrganizationTicketHistory($viewer);

            return $query->where(function (Builder $query) use ($department, $canViewOrganizationTickets): void {
                $query->where(function (Builder $departmentQuery) use ($department): void {
                    $departmentQuery->where('department_id', $department->id)
                        ->where(function (Builder $domainQuery): void {
                            $domainQuery->whereIn('event_domain', ['department', 'cr_permissions'])
                                ->orWhere('event_type', 'staff.department_changed');
                        });
                });

                if ($canViewOrganizationTickets) {
                    $query->orWhere('event_domain', 'tickets');
                }
            });
        }

        if ($viewer->role === StaffRole::DepartmentStaff && $viewer->department_id !== null) {
            $domains = ['department'];
            $customerRelations = Department::customerRelations();
            $isCrDepartmentStaff = $customerRelations && (int) $viewer->department_id === (int) $customerRelations->id;
            if ($isCrDepartmentStaff && $viewer->can('access-cr-department_events')) {
                $domains[] = 'cr_permissions';
            }

            $canViewOrganizationTickets = $isCrDepartmentStaff
                && app(TicketAuthorization::class)->canViewOrganizationTicketHistory($viewer);

            return $query->where(function (Builder $query) use ($domains, $viewer, $canViewOrganizationTickets): void {
                $query->where(function (Builder $departmentQuery) use ($domains, $viewer): void {
                    $departmentQuery->where('department_id', $viewer->department_id)
                        ->where(function (Builder $domainQuery) use ($domains): void {
                            $domainQuery->whereIn('event_domain', $domains)
                                ->orWhere('event_type', 'staff.department_changed');
                        });
                });

                if ($canViewOrganizationTickets) {
                    $query->orWhere('event_domain', 'tickets');
                }
            });
        }

        return $query->whereRaw('1 = 0');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function previousDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'previous_department_id');
    }

    public function newDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'new_department_id');
    }
}
