@extends('layouts.super-admin')

@section('title', 'Edit Staff Account')

@section('content')
<div class="mx-auto max-w-4xl space-y-7">
    <header>
        <a href="{{ route('staff.index') }}" class="text-sm font-semibold text-blue-700 hover:text-blue-900">Back to staff accounts</a>
        <p class="mt-4 text-sm font-semibold text-blue-700">Administration</p>
        <h2 class="mt-1 text-3xl font-bold tracking-tight text-slate-950">Edit staff account</h2>
        <p class="mt-2 text-sm text-slate-600">Update {{ $staff->name }}'s account details and authorized access.</p>
    </header>

    @if($staff->role === \App\Enums\StaffRole::DepartmentStaff && auth()->user()->can('manage-customer-relations-permissions', $staff))
        <a href="{{ route('staff.cr-permissions.index', $staff) }}" class="inline-flex rounded-lg border border-indigo-200 bg-indigo-50 px-4 py-2.5 text-sm font-semibold text-indigo-800">Manage scoped CR permissions</a>
    @endif
    @if(auth()->user()->role === \App\Enums\StaffRole::SuperAdmin)
        <a href="{{ route('staff.private-history', $staff->id) }}" class="inline-flex rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700">Private account history</a>
    @endif

    <x-ui.card class="overflow-hidden">
        <form method="post" action="{{ route('staff.update', $staff) }}" class="space-y-6 p-5 sm:p-6">
            @csrf @method('PUT')
            <fieldset class="grid gap-4 sm:grid-cols-2">
                <legend class="mb-3 text-sm font-semibold text-slate-800">Identity and contact</legend>
                <label class="block text-sm font-medium text-slate-700">Employee ID<input name="employee_id" value="{{ old('employee_id', $staff->employee_id) }}" required maxlength="255" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">@error('employee_id')<span class="mt-1 block text-sm text-rose-700">{{ $message }}</span>@enderror</label>
                <label class="block text-sm font-medium text-slate-700">Full name<input name="name" value="{{ old('name', $staff->name) }}" required maxlength="255" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">@error('name')<span class="mt-1 block text-sm text-rose-700">{{ $message }}</span>@enderror</label>
                <label class="block text-sm font-medium text-slate-700">Username<input name="username" value="{{ old('username', $staff->username) }}" required maxlength="255" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">@error('username')<span class="mt-1 block text-sm text-rose-700">{{ $message }}</span>@enderror</label>
                <label class="block text-sm font-medium text-slate-700">Email<input name="email" type="email" value="{{ old('email', $staff->email) }}" required maxlength="255" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">@error('email')<span class="mt-1 block text-sm text-rose-700">{{ $message }}</span>@enderror</label>
            </fieldset>
            <fieldset class="grid gap-4 sm:grid-cols-2">
                <legend class="mb-3 text-sm font-semibold text-slate-800">Role and department</legend>
                <label class="block text-sm font-medium text-slate-700">Role<select name="role" data-department-role required class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                    @foreach (\App\Enums\StaffRole::cases() as $role)
                        @if (auth()->user()->role === \App\Enums\StaffRole::SuperAdmin || ($role !== \App\Enums\StaffRole::SuperAdmin && ($role !== \App\Enums\StaffRole::Admin || $staff->role === \App\Enums\StaffRole::Admin)))
                            <option value="{{ $role->value }}" @selected(old('role', $staff->role->value) === $role->value)>{{ $role->name }}</option>
                        @endif
                    @endforeach
                </select></label>
                <div data-department-field><label data-department-picker class="block text-sm font-medium text-slate-700">Department<select name="department_id" data-department-select class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                    <option value="">No department</option>
                    @if ($staff->department && ! $staff->department->is_active)
                        <option value="{{ $staff->department->id }}" @selected((string) old('department_id', $staff->department_id) === (string) $staff->department->id)>{{ $staff->department->name }} (inactive, current assignment{{ $staff->department->isUnmarkedCustomerRelationsDuplicate() ? ', unmarked duplicate' : '' }})</option>
                    @endif
                    @if ($staff->department && $staff->department->is_active && $staff->department->isUnmarkedCustomerRelationsDuplicate())
                        <option value="{{ $staff->department->id }}" @selected((string) old('department_id', $staff->department_id) === (string) $staff->department->id)>{{ $staff->department->name }} (unmarked duplicate, existing assignment only)</option>
                    @endif
                    @foreach ($departments as $department)
                        <option value="{{ $department->id }}" @selected((string) old('department_id', $staff->department_id) === (string) $department->id)>{{ $department->name }}</option>
                    @endforeach
                </select></label><span data-department-note class="mt-1 block text-xs font-normal text-slate-500">Admin and Department Staff require a department. New assignments must use active departments.</span><p data-department-locked data-cr-name="{{ $customerRelationsDepartment?->name ?? 'Unavailable' }}" hidden class="mt-1 text-sm font-medium text-slate-700">Department: <span data-locked-department>{{ $customerRelationsDepartment?->name ?? 'Unavailable' }}</span> <span class="font-normal text-slate-500">(automatically assigned)</span></p><p class="mt-1 text-sm text-rose-700">@error('department_id'){{ $message }}@enderror</p></div>
                <label class="block text-sm font-medium text-slate-700 sm:col-span-2">Reason for role or department changes<input name="reason" value="{{ old('reason') }}" minlength="10" maxlength="5000" placeholder="Required when changing role or department" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm"></label>
            </fieldset>
            <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                <a href="{{ route('staff.index') }}" class="inline-flex min-h-10 items-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700">Cancel</a>
                <x-ui.button>Save changes</x-ui.button>
            </div>
        </form>
    </x-ui.card>

    @can('manage-staff-activation', $staff)
        <x-ui.card class="overflow-hidden" aria-labelledby="access-heading">
            <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
                <h3 id="access-heading" class="font-semibold text-slate-950">Manage access</h3>
                <p class="mt-1 text-sm text-slate-500">Current status: <x-ui.badge :variant="$staff->is_active ? 'success' : 'warning'">{{ $staff->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></p>
            </div>
            <form method="post" action="{{ route('staff.activation', $staff) }}" class="flex flex-col gap-4 p-5 sm:flex-row sm:items-end sm:justify-between sm:p-6" onsubmit="return confirm('Change access for {{ $staff->name }}?');">
                @csrf @method('PATCH')
                <label class="block w-full text-sm font-medium text-slate-700 sm:max-w-xl">Reason for access change
                    <input name="reason" required minlength="10" maxlength="5000" value="{{ old('reason') }}" placeholder="At least 10 characters" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                </label>
                <x-ui.button :variant="$staff->is_active ? 'danger' : 'secondary'">{{ $staff->is_active ? 'Deactivate account' : 'Reactivate account' }}</x-ui.button>
            </form>
        </x-ui.card>
    @endcan
</div>
@endsection
