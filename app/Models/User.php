<?php

namespace App\Models;

use App\Enums\StaffRole;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use InvalidArgumentException;

#[Fillable(['employee_id', 'name', 'username', 'email', 'password', 'role', 'department_id', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            if (! $user->exists && $user->role === null) {
                throw new InvalidArgumentException('A staff role must be explicitly assigned.');
            }

            if (! $user->exists && (blank($user->employee_id) || blank($user->name) || blank($user->username) || blank($user->email) || blank($user->password))) {
                throw new InvalidArgumentException('Employee ID, full name, username, email, and password are required for staff accounts.');
            }

            if (($user->employee_id !== null || $user->username !== null || $user->email !== null)
                && self::identifiersConflict($user->employee_id, $user->username, $user->email, $user->getKey())) {
                throw new InvalidArgumentException('Employee ID, username, and email must be unique across all staff identifiers.');
            }

            if ($user->role === StaffRole::SuperAdmin && $user->department_id !== null) {
                throw new InvalidArgumentException('Super Admin accounts cannot be assigned to a department.');
            }
            if (in_array($user->role, [StaffRole::Admin, StaffRole::DepartmentStaff], true) && $user->department_id === null) {
                throw new InvalidArgumentException('Please select a department for this account.');
            }
            if ($user->role === StaffRole::Cr) {
                $canonical = Department::customerRelations();
                if (! $canonical || ! $canonical->is_active) {
                    throw new InvalidArgumentException('The active Customer Relations department is not available.');
                }
                if ($user->department_id === null) {
                    $user->department_id = $canonical->id;
                } elseif ((int) $user->department_id !== (int) $canonical->id) {
                    throw new InvalidArgumentException('Customer Relations accounts must belong to the Customer Relations department.');
                }
            }
        });
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function createdTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'encoded_by_user_id');
    }

    public function assignedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'assigned_staff_id');
    }

    public function ticketEvents(): HasMany
    {
        return $this->hasMany(TicketEvent::class, 'actor_user_id');
    }

    public function hasRole(StaffRole $role): bool
    {
        return $this->role === $role;
    }

    public static function findByLoginIdentifier(string $identifier): ?self
    {
        $normalized = mb_strtolower($identifier);

        return self::query()
            ->where(function ($query) use ($normalized): void {
                $query->whereRaw('LOWER(employee_id) = ?', [$normalized])
                    ->orWhereRaw('LOWER(username) = ?', [$normalized])
                    ->orWhereRaw('LOWER(email) = ?', [$normalized]);
            })
            ->first();
    }

    public static function identifiersConflict(?string $employeeId, ?string $username, ?string $email, ?int $ignoreUserId = null): bool
    {
        $identifiers = array_values(array_unique(array_filter(array_map(
            fn (?string $identifier): ?string => $identifier === null || $identifier === '' ? null : mb_strtolower($identifier),
            [$employeeId, $username, $email],
        ), fn (?string $identifier): bool => $identifier !== null)));

        if (count($identifiers) !== count(array_filter([$employeeId, $username, $email], fn (?string $identifier): bool => $identifier !== null && $identifier !== ''))) {
            return true;
        }

        if ($identifiers === []) {
            return false;
        }

        return self::query()
            ->when($ignoreUserId !== null, fn ($query) => $query->where('id', '<>', $ignoreUserId))
            ->where(function ($query) use ($identifiers): void {
                foreach (['employee_id', 'username', 'email'] as $column) {
                    foreach ($identifiers as $identifier) {
                        $query->orWhereRaw("LOWER($column) = ?", [$identifier]);
                    }
                }
            })
            ->exists();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => StaffRole::class,
            'is_active' => 'boolean',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
