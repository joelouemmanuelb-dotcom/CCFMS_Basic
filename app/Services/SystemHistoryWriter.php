<?php

namespace App\Services;

use App\Models\AdminAccountChangeRequest;
use App\Models\Department;
use App\Models\StaffGovernanceAudit;
use App\Models\SystemHistoryEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

class SystemHistoryWriter
{
    private const EVENT_DOMAINS = [
        'staff.created' => 'staff',
        'staff.updated' => 'staff',
        'staff.role_changed' => 'staff',
        'staff.department_changed' => 'staff',
        'staff.activated' => 'staff',
        'staff.deactivated' => 'staff',
        'governance.requested' => 'governance',
        'governance.recommended' => 'governance',
        'governance.approved' => 'governance',
        'governance.rejected' => 'governance',
        'governance.admin_account_change_requested' => 'governance',
        'governance.admin_account_change_approved' => 'governance',
        'governance.admin_account_change_rejected' => 'governance',
        'governance.admin_account_change_stale' => 'governance',
        'department.created' => 'department',
        'department.updated' => 'department',
        'department.activated' => 'department',
        'department.deactivated' => 'department',
        'message.created' => 'messaging',
        'message.recipient_assigned' => 'messaging',
        'message.read' => 'messaging',
        'message.acknowledged' => 'messaging',
        'message.archived' => 'messaging',
        'permission.granted' => 'cr_permissions',
        'permission.revoked' => 'cr_permissions',
        'conversation.deactivation_archived' => 'messaging',
        'communications.published' => 'communications',
        'communications.recipient_assigned' => 'communications',
        'communications.acknowledged' => 'communications',
        'communications.archived' => 'communications',
    ];

    private const DETAIL_FIELDS = [
        'staff.created' => ['role', 'is_active'],
        'staff.updated' => ['changed_fields'],
        'staff.role_changed' => ['before_role', 'after_role'],
        'staff.department_changed' => ['before_department_id', 'after_department_id'],
        'staff.activated' => ['previous_active', 'new_active'],
        'staff.deactivated' => ['previous_active', 'new_active'],
        'governance.requested' => ['request_id', 'request_type'],
        'governance.recommended' => ['request_id', 'request_type'],
        'governance.approved' => ['request_id', 'request_type'],
        'governance.rejected' => ['request_id', 'request_type'],
        'governance.admin_account_change_requested' => ['request_id', 'changed_fields'],
        'governance.admin_account_change_approved' => ['request_id', 'changed_fields'],
        'governance.admin_account_change_rejected' => ['request_id', 'changed_fields'],
        'governance.admin_account_change_stale' => ['request_id', 'changed_fields'],
        'department.created' => [],
        'department.updated' => ['changed_fields', 'before', 'after'],
        'department.activated' => ['previous_active', 'new_active'],
        'department.deactivated' => ['previous_active', 'new_active'],
        'message.created' => ['priority', 'is_announcement', 'requires_acknowledgment', 'recipient_count'],
        'message.recipient_assigned' => ['message_id'],
        'message.read' => ['message_id'],
        'message.acknowledged' => ['message_id'],
        'message.archived' => ['message_id'],
        'permission.granted' => ['grant_id', 'scope'],
        'permission.revoked' => ['grant_id', 'scope'],
        'conversation.deactivation_archived' => ['conversation_count', 'reason'],
        'communications.published' => ['category','recipient_count'],
        'communications.recipient_assigned' => ['message_id'],
        'communications.acknowledged' => ['message_id'],
        'communications.archived' => ['message_id','category'],
    ];

    private const SAFE_USER_CHANGE_FIELDS = ['employee_id', 'name', 'username', 'email'];
    private const SAFE_DEPARTMENT_CHANGE_FIELDS = ['name', 'code', 'is_active'];

    public function recordsGovernanceAction(string $action): bool
    {
        return in_array($action, [
            'staff.created', 'staff.identity_updated', 'staff.role_changed', 'staff.department_changed',
            'staff.activated', 'staff.deactivated', 'promotion.requested', 'promotion.approved',
            'promotion.rejected', 'super_admin.recommended', 'staff.admin_change_request_submitted',
            'staff.admin_change_request_approved', 'staff.admin_change_request_rejected',
            'staff.admin_change_request_stale',
        ], true);
    }

    public function record(
        string $eventType,
        ?User $actor,
        ?User $subject = null,
        array $details = [],
        ?Department $department = null,
        ?Model $source = null,
        ?string $deduplicationKey = null,
        ?string $correlationId = null,
        ?Department $previousDepartment = null,
        ?Department $newDepartment = null,
        ?array $systemActorSnapshot = null,
        ?array $subjectSnapshotOverride = null,
    ): ?SystemHistoryEvent {
        if (! isset(self::EVENT_DOMAINS[$eventType])) {
            throw new InvalidArgumentException('Unsupported system history event type.');
        }

        $details = $this->validateDetails($eventType, $details);
        if ($actor === null && (! is_array($systemActorSnapshot)
            || ($systemActorSnapshot['type'] ?? null) !== 'system'
            || ! is_string($systemActorSnapshot['label'] ?? null)
            || trim($systemActorSnapshot['label']) === '')) {
            throw new InvalidArgumentException('Events without a user actor require an explicit system identity snapshot.');
        }

        // This keeps the feature deployable before its additive migration is applied.
        if (! Schema::hasTable('system_history_events')) {
            return null;
        }
        if (DB::transactionLevel() < 1) {
            throw new LogicException('System history events must be written inside the source operation transaction.');
        }
        if ($source === null || ! $source->exists || $source->getKey() === null) {
            throw new InvalidArgumentException('System history events require a persisted source record for idempotency.');
        }

        $sourceType = Str::snake(class_basename($source));
        $sourceId = (string) $source->getKey();
        $deduplicationKey ??= $sourceType.':'.$sourceId.':'.$eventType;
        if (mb_strlen($deduplicationKey) > 191) {
            throw new InvalidArgumentException('System history deduplication keys may not exceed 191 characters.');
        }

        $actorSnapshot = $actor === null ? $this->systemSnapshot($systemActorSnapshot) : $this->userSnapshot($actor);
        $subjectSnapshot = $subject === null
            ? $this->safeUserSnapshot($subjectSnapshotOverride)
            : $this->userSnapshot($subject);
        $departmentSnapshot = $department ?? $newDepartment ?? $previousDepartment;

        return SystemHistoryEvent::query()->firstOrCreate(
            ['deduplication_key' => $deduplicationKey],
            [
                'event_type' => $eventType,
                'event_domain' => self::EVENT_DOMAINS[$eventType],
                'occurred_at' => now('UTC'),
                'actor_user_id' => $actor?->id,
                'actor_snapshot' => $actorSnapshot,
                'subject_user_id' => $subject?->id,
                'subject_snapshot' => $subjectSnapshot,
                'department_id' => $departmentSnapshot?->id,
                'department_snapshot' => $departmentSnapshot === null ? null : $this->departmentSnapshot($departmentSnapshot),
                'previous_department_id' => $previousDepartment?->id,
                'previous_department_snapshot' => $previousDepartment === null ? null : $this->departmentSnapshot($previousDepartment),
                'new_department_id' => $newDepartment?->id,
                'new_department_snapshot' => $newDepartment === null ? null : $this->departmentSnapshot($newDepartment),
                'details' => $details,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'correlation_id' => $correlationId,
                'created_at' => now('UTC'),
            ],
        );
    }

    public function recordGovernanceAudit(StaffGovernanceAudit $audit): ?SystemHistoryEvent
    {
        if (! $this->recordsGovernanceAction($audit->action)) {
            return null;
        }

        $before = is_array($audit->before_values) ? $audit->before_values : [];
        $after = is_array($audit->after_values) ? $audit->after_values : [];
        $actor = $audit->actor_id === null ? null : User::query()->find($audit->actor_id);
        $subject = $audit->target_user_id === null ? null : User::query()->find($audit->target_user_id);
        $type = $audit->action;
        $eventType = match ($type) {
            'staff.created' => 'staff.created',
            'staff.identity_updated' => 'staff.updated',
            'staff.role_changed' => 'staff.role_changed',
            'staff.department_changed' => 'staff.department_changed',
            'staff.activated' => 'staff.activated',
            'staff.deactivated' => 'staff.deactivated',
            'promotion.requested' => 'governance.requested',
            'super_admin.recommended' => 'governance.recommended',
            'promotion.approved' => 'governance.approved',
            'promotion.rejected' => 'governance.rejected',
            'staff.admin_change_request_submitted' => 'governance.admin_account_change_requested',
            'staff.admin_change_request_approved' => 'governance.admin_account_change_approved',
            'staff.admin_change_request_rejected' => 'governance.admin_account_change_rejected',
            'staff.admin_change_request_stale' => 'governance.admin_account_change_stale',
        };

        $details = match ($eventType) {
            'staff.created' => array_filter([
                'role' => $after['role'] ?? null,
                'is_active' => $after['is_active'] ?? null,
            ], fn ($value): bool => $value !== null),
            'staff.updated' => ['changed_fields' => $this->changedFields($before, $after, self::SAFE_USER_CHANGE_FIELDS)],
            'staff.role_changed' => array_filter([
                'before_role' => $before['role'] ?? null,
                'after_role' => $after['role'] ?? null,
            ], fn ($value): bool => $value !== null),
            'staff.department_changed' => array_filter([
                'before_department_id' => $before['department_id'] ?? null,
                'after_department_id' => $after['department_id'] ?? null,
            ], fn ($value): bool => $value !== null),
            'staff.activated', 'staff.deactivated' => array_filter([
                'previous_active' => $before['is_active'] ?? null,
                'new_active' => $after['is_active'] ?? null,
            ], fn ($value): bool => $value !== null),
            'governance.requested', 'governance.recommended' => array_filter([
                'request_id' => $after['request_id'] ?? null,
                'request_type' => $after['type'] ?? null,
            ], fn ($value): bool => $value !== null),
            'governance.admin_account_change_requested', 'governance.admin_account_change_approved',
            'governance.admin_account_change_rejected', 'governance.admin_account_change_stale' => [
                'request_id' => $after['_request']['id'] ?? $before['_request']['id'] ?? null,
                'changed_fields' => $this->changedFields($before, $after, self::SAFE_USER_CHANGE_FIELDS),
            ],
            default => [],
        };

        $previousDepartment = isset($before['department_id']) ? Department::query()->find((int) $before['department_id']) : null;
        $newDepartment = isset($after['department_id']) ? Department::query()->find((int) $after['department_id']) : null;
        $department = $newDepartment ?? $previousDepartment ?? $subject?->department;
        $actorSnapshot = $actor === null && $audit->actor_type === 'system'
            ? ['type' => 'system', 'label' => $audit->actor_label ?? 'System operation']
            : null;

        return $this->record(
            eventType: $eventType,
            actor: $actor,
            subject: $subject,
            details: $details,
            department: $department,
            source: $audit,
            previousDepartment: $previousDepartment,
            newDepartment: $newDepartment,
            systemActorSnapshot: $actorSnapshot,
            subjectSnapshotOverride: $subject === null ? $this->safeUserSnapshot($after ?: $before) : null,
        );
    }

    public function departmentChangeDetails(array $before, array $after): array
    {
        $safeBefore = array_intersect_key($before, array_flip(self::SAFE_DEPARTMENT_CHANGE_FIELDS));
        $safeAfter = array_intersect_key($after, array_flip(self::SAFE_DEPARTMENT_CHANGE_FIELDS));

        return [
            'changed_fields' => $this->changedFields($safeBefore, $safeAfter, self::SAFE_DEPARTMENT_CHANGE_FIELDS),
            'before' => $safeBefore,
            'after' => $safeAfter,
        ];
    }

    private function validateDetails(string $eventType, array $details): array
    {
        $unknown = array_diff(array_keys($details), self::DETAIL_FIELDS[$eventType]);
        if ($unknown !== []) {
            throw new InvalidArgumentException('System history details contain unsupported fields.');
        }

        foreach ($details as $key => $value) {
            if (preg_match('/password|secret|token|hash|credential|session|body|content/i', (string) $key)) {
                throw new InvalidArgumentException('System history details may not contain credentials or message content.');
            }
            if (in_array($key, ['before', 'after'], true)) {
                $safeFields = self::SAFE_DEPARTMENT_CHANGE_FIELDS;
                if (! is_array($value) || array_diff(array_keys($value), $safeFields) !== []) {
                    throw new InvalidArgumentException('System history snapshots contain unsupported fields.');
                }
                foreach ($value as $snapshotValue) {
                    if (! is_string($snapshotValue) && ! is_bool($snapshotValue) && ! is_int($snapshotValue) && $snapshotValue !== null) {
                        throw new InvalidArgumentException('System history snapshots may contain safe scalar values only.');
                    }
                }
                continue;
            }
            if ($key === 'changed_fields') {
                if (! is_array($value) || array_diff($value, $eventType === 'department.updated' ? self::SAFE_DEPARTMENT_CHANGE_FIELDS : self::SAFE_USER_CHANGE_FIELDS) !== []) {
                    throw new InvalidArgumentException('System history changed fields are invalid.');
                }
                continue;
            }
            if (! is_string($value) && ! is_bool($value) && ! is_int($value)) {
                throw new InvalidArgumentException('System history details may contain safe scalar values only.');
            }
        }

        return $details;
    }

    private function changedFields(array $before, array $after, array $allowed): array
    {
        $changed = [];
        foreach ($allowed as $field) {
            if (($before[$field] ?? null) !== ($after[$field] ?? null)) {
                $changed[] = $field;
            }
        }

        return $changed;
    }

    private function userSnapshot(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'employee_id' => $user->employee_id,
            'username' => $user->username,
            'role' => $user->role?->value,
            'is_active' => (bool) $user->is_active,
        ];
    }

    private function safeUserSnapshot(?array $snapshot): ?array
    {
        if ($snapshot === null) {
            return null;
        }

        return array_intersect_key($snapshot, array_flip(['id', 'name', 'employee_id', 'username', 'role', 'is_active']));
    }

    private function systemSnapshot(array $snapshot): array
    {
        return ['type' => 'system', 'label' => trim($snapshot['label'])];
    }

    private function departmentSnapshot(Department $department): array
    {
        return [
            'id' => $department->id,
            'name' => $department->name,
            'code' => $department->code,
            'is_active' => (bool) $department->is_active,
        ];
    }
}
