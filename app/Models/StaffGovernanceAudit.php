<?php

namespace App\Models;

use App\Enums\StaffRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Services\SystemHistoryWriter;
use LogicException;

class StaffGovernanceAudit extends Model
{
    public const PRIVATE_SELF_ACTIONS = ['staff.profile_updated', 'staff.password_changed'];

    protected $fillable = ['actor_id', 'actor_type', 'actor_label', 'target_user_id', 'action', 'before_values', 'after_values', 'reason'];
    protected function casts(): array { return ['before_values' => 'array', 'after_values' => 'array']; }

    public function scopePrivateSelfChangesFor(Builder $query, User|int $owner): Builder
    {
        $ownerId = $owner instanceof User ? $owner->getKey() : $owner;

        return $query->where('actor_id', $ownerId)
            ->where('target_user_id', $ownerId)
            ->whereIn('action', self::PRIVATE_SELF_ACTIONS);
    }

    public function scopeVisibleInGovernanceHistoryTo(Builder $query, User $viewer): Builder
    {
        if ($viewer->role !== StaffRole::Admin) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($viewer): void {
            $query->whereNotIn('action', self::PRIVATE_SELF_ACTIONS)
                ->orWhereColumn('actor_id', '<>', 'target_user_id')
                ->orWhere('target_user_id', $viewer->getKey());
        });
    }

    public static function record(?User $actor, ?User $target, string $action, ?array $before, ?array $after, ?string $reason = null, string $actorType = 'user', ?string $actorLabel = null): self
    {
        $writer = app(SystemHistoryWriter::class);
        $writeToLedger = $writer->recordsGovernanceAction($action) && Schema::hasTable('system_history_events');
        if ($writeToLedger && DB::transactionLevel() < 1) {
            throw new LogicException('Governance audit and system history must share the source operation transaction.');
        }

        $audit = static::create([
            'actor_id' => $actor?->id,
            'actor_type' => $actorType,
            'actor_label' => $actorLabel,
            'target_user_id' => $target?->id,
            'action' => $action,
            'before_values' => $before,
            'after_values' => $after,
            'reason' => $reason,
        ]);

        if ($writeToLedger) {
            $writer->recordGovernanceAudit($audit);
        }

        return $audit;
    }

    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'actor_id'); }
    public function target(): BelongsTo { return $this->belongsTo(User::class, 'target_user_id'); }
}
