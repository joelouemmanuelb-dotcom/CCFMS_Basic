<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use LogicException;

class PrivateAccountChangeHistory extends Model
{
    public const PROFILE_FIELDS = ['name', 'username', 'email'];

    protected $table = 'private_account_change_history';

    protected $fillable = ['user_id', 'user_snapshot', 'event_type', 'before_values', 'after_values', 'occurred_at', 'created_at'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'user_snapshot' => 'array',
            'before_values' => 'array',
            'after_values' => 'array',
            'occurred_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Private account history is append-only.'));
        static::deleting(fn () => throw new LogicException('Private account history is append-only.'));
    }

    public static function record(User $user, string $eventType, array $before, array $after): ?self
    {
        if (! in_array($eventType, ['staff.profile_updated', 'staff.password_changed'], true)) {
            throw new InvalidArgumentException('Unsupported private account history event type.');
        }

        $allowed = $eventType === 'staff.profile_updated' ? self::PROFILE_FIELDS : ['password_changed'];
        foreach ([$before, $after] as $snapshot) {
            if (array_diff(array_keys($snapshot), $allowed) !== [] || array_diff($allowed, array_keys($snapshot)) !== []) {
                throw new InvalidArgumentException('Private account history contains unsupported snapshot fields.');
            }
        }
        if ($eventType === 'staff.password_changed'
            && (! is_bool($before['password_changed']) || ! is_bool($after['password_changed'])
                || $before['password_changed'] !== false || $after['password_changed'] !== true)) {
            throw new InvalidArgumentException('Password history may contain metadata only.');
        }
        foreach ([$before, $after] as $snapshot) {
            foreach ($snapshot as $value) {
                if (! is_string($value) && ! is_bool($value)) {
                    throw new InvalidArgumentException('Private account history snapshots must contain safe scalar values.');
                }
            }
        }

        if (! Schema::hasTable('private_account_change_history')) {
            return null;
        }
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Private account history must be written in the account change transaction.');
        }

        return static::query()->create([
            'user_id' => $user->id,
            'user_snapshot' => [
                'id' => $user->id,
                'name' => $user->name,
                'employee_id' => $user->employee_id,
                'username' => $user->username,
            ],
            'event_type' => $eventType,
            'before_values' => $before,
            'after_values' => $after,
            'occurred_at' => now('UTC'),
            'created_at' => now('UTC'),
        ]);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
