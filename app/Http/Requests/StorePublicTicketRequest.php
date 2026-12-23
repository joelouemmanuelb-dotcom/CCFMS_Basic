<?php

namespace App\Http\Requests;

use App\Enums\TicketCategory;
use App\Models\Department;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePublicTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_name' => ['required', 'string', 'max:160'],
            'subject' => ['required', 'string', 'max:200'],
            'customer_description' => ['required', 'string', 'max:10000'],
            'category' => ['required', Rule::in(array_map(static fn (TicketCategory $category): string => $category->value, TicketCategory::cases()))],
            'customer_selected_department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('is_active', true)],
            'customer_email' => ['nullable', 'email', 'max:254'],
            'customer_phone' => ['nullable', 'string', 'max:40', 'regex:/^[+0-9().\-\s]+$/'],
            'privacy_acknowledged' => ['accepted'],
            'submission_key' => ['required', 'string', 'regex:/\A[a-zA-Z0-9]{64}\z/'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator): void {
            if (! $this->filled('customer_email') && ! $this->filled('customer_phone')) {
                $validator->errors()->add('customer_email', 'Provide an email address or a phone number.');
            }

            $sessionKey = $this->session()->get('ticket_submission_key');
            if (! is_string($sessionKey) || ! hash_equals($sessionKey, (string) $this->input('submission_key'))) {
                $validator->errors()->add('submission_key', 'Refresh the form before submitting again.');
            }

            if ($this->filled('customer_selected_department_id')
                && ! Department::availableForStaffAssignment()->whereKey($this->integer('customer_selected_department_id'))->exists()) {
                $validator->errors()->add('customer_selected_department_id', 'Choose an active department available for ticket intake.');
            }
        });
    }
}
