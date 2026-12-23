<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

#[Fillable(['ticket_id', 'department_id', 'outcome', 'explanation', 'state', 'decision', 'expected_department_ids', 'origin_category', 'origin_subcategory', 'origin_assigned_department_id', 'origin_expected_department_ids', 'origin_mapping_snapshots', 'reviewed_by_user_id', 'review_reason', 'reviewed_at'])]
class TicketRoutingWarning extends Model
{
    protected static function booted(): void
    {
        static::updating(function (TicketRoutingWarning $warning): void {
            foreach (['origin_category', 'origin_subcategory', 'origin_assigned_department_id', 'origin_expected_department_ids', 'origin_mapping_snapshots'] as $field) {
                if ($warning->isDirty($field)) {
                    throw new LogicException('Ticket routing warning origin snapshots are immutable.');
                }
            }
        });
    }

    protected function casts(): array
    {
        return ['reviewed_at' => 'immutable_datetime', 'expected_department_ids' => 'array', 'origin_expected_department_ids' => 'array', 'origin_mapping_snapshots' => 'array'];
    }
}
