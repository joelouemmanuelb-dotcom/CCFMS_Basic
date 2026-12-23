<?php

namespace App\Http\Requests;

use App\Enums\StaffRole;
use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Models\Department;
use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreStaffTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Ticket::class) ?? false;
    }

    public function rules(): array
    {
        $departmentRule = Rule::exists('departments', 'id')->where('is_active', true);
        if ($this->user()?->role === StaffRole::DepartmentStaff) {
            $departmentRule->where('id', $this->user()->department_id);
        }

        return [
            'customer_name' => ['required', 'string', 'max:160'],
            'subject' => ['required', 'string', 'max:200'],
            'customer_description' => ['required', 'string', 'max:10000'],
            'category' => ['required', Rule::in(array_map(static fn (TicketCategory $category): string => $category->value, TicketCategory::cases()))],
            'priority' => ['required', Rule::in(array_map(static fn (TicketPriority $priority): string => $priority->value, TicketPriority::cases()))],
            'customer_selected_department_id' => ['required', 'integer', $departmentRule],
            'customer_email' => ['nullable', 'email', 'max:254'],
            'customer_phone' => ['nullable', 'string', 'max:40', 'regex:/^[+0-9().\-\s]+$/'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator): void {
            if (! $this->filled('customer_email') && ! $this->filled('customer_phone')) {
                $validator->errors()->add('customer_email', 'Provide an email address or a phone number.');
            }

            if ($this->filled('customer_selected_department_id')
                && ! Department::availableForStaffAssignment()->whereKey($this->integer('customer_selected_department_id'))->exists()) {
                $validator->errors()->add('customer_selected_department_id', 'Choose an active department available for ticket intake.');
            }
        });
    }
}
