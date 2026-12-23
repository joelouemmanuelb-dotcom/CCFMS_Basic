<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'code', 'is_active'])]
class Department extends Model
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_customer_relations' => 'boolean'];
    }

    public function staff(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function customerSelectedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'customer_selected_department_id');
    }

    public function assignedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'assigned_department_id');
    }

    public static function availableForStaffAssignment(): Builder
    {
        return static::query()
            ->where('is_active', true)
            ->where(function (Builder $query): void {
                $query->where('is_customer_relations', true)
                    ->orWhereRaw('LOWER(TRIM(name)) <> ?', ['customer relations']);
            });
    }

    public function isUnmarkedCustomerRelationsDuplicate(): bool
    {
        return ! $this->is_customer_relations
            && mb_strtolower(trim((string) $this->name)) === 'customer relations';
    }

    public static function customerRelations(): ?self
    {
        return static::query()->where('is_customer_relations', true)->first();
    }
}
