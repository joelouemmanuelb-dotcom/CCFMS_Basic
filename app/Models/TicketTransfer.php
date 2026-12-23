<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['ticket_id', 'ticket_reference', 'from_department_id', 'to_department_id', 'transferred_by_user_id', 'assigned_staff_id', 'reason', 'result', 'transferred_at'])]
class TicketTransfer extends Model
{
    public function fromDepartment()
    {
        return $this->belongsTo(Department::class, 'from_department_id');
    }

    public function toDepartment()
    {
        return $this->belongsTo(Department::class, 'to_department_id');
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'transferred_by_user_id');
    }

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }

    public function assignedStaff()
    {
        return $this->belongsTo(User::class, 'assigned_staff_id');
    }

    protected function casts(): array
    {
        return ['transferred_at' => 'immutable_datetime'];
    }
}
