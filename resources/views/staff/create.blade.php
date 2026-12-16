@extends('layouts.super-admin')

@section('title', 'Add Staff Account')

@section('content')
<div class="mx-auto max-w-4xl space-y-7">
    <header>
        <a href="{{ route('staff.index') }}" class="text-sm font-semibold text-blue-700 hover:text-blue-900">Back to staff accounts</a>
        <p class="mt-4 text-sm font-semibold text-blue-700">Administration</p>
        <h2 class="mt-1 text-3xl font-bold tracking-tight text-slate-950">Add staff account</h2>
        <p class="mt-2 text-sm text-slate-600">Set up identity, sign-in details, and initial access.</p>
    </header>

    <x-ui.card class="overflow-hidden">
        <form method="post" action="{{ route('staff.store') }}" class="space-y-6 p-5 sm:p-6">
            @csrf
            <fieldset class="grid gap-4 sm:grid-cols-2">
                <legend class="mb-3 text-sm font-semibold text-slate-800">Identity and contact</legend>
                <label class="block text-sm font-medium text-slate-700">Employee ID<input name="employee_id" value="{{ old('employee_id') }}" required maxlength="255" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">@error('employee_id')<span class="mt-1 block text-sm text-rose-700">{{ $message }}</span>@enderror</label>
                <label class="block text-sm font-medium text-slate-700">Full name<input name="name" value="{{ old('name') }}" required maxlength="255" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">@error('name')<span class="mt-1 block text-sm text-rose-700">{{ $message }}</span>@enderror</label>
                <label class="block text-sm font-medium text-slate-700">Username<input name="username" value="{{ old('username') }}" required maxlength="255" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">@error('username')<span class="mt-1 block text-sm text-rose-700">{{ $message }}</span>@enderror</label>
                <label class="block text-sm font-medium text-slate-700">Email<input name="email" type="email" value="{{ old('email') }}" required maxlength="255" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">@error('email')<span class="mt-1 block text-sm text-rose-700">{{ $message }}</span>@enderror</label>
            </fieldset>
            <fieldset class="grid gap-4 sm:grid-cols-2">
                <legend class="mb-3 text-sm font-semibold text-slate-800">Initial access</legend>
                <label class="block text-sm font-medium text-slate-700">Temporary password<input name="password" type="password" minlength="12" autocomplete="new-password" required class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm"><span class="mt-1 block text-xs font-normal text-slate-500">At least 12 characters.</span></label>
                <label class="block text-sm font-medium text-slate-700">Role<select name="role" data-department-role required class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">@foreach (\App\Enums\StaffRole::cases() as $role)<option value="{{ $role->value }}" @selected(old('role', \App\Enums\StaffRole::Cr->value) === $role->value)>{{ $role->name }}</option>@endforeach</select></label>
                <div class="sm:col-span-2" data-department-field>
                    <label data-department-picker class="block text-sm font-medium text-slate-700">Department<select name="department_id" data-department-select class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"><option value="">Choose a department</option>@foreach ($departments as $department)<option value="{{ $department->id }}" @selected(old('department_id') == $department->id)>{{ $department->name }}</option>@endforeach</select></label>
                    <p class="mt-1 text-xs text-slate-500" data-department-note>Required for Admin and Department Staff. Only active departments can be newly assigned.</p>
                    <p data-department-locked data-cr-name="{{ $customerRelationsDepartment?->name ?? 'Unavailable' }}" hidden class="mt-1 text-sm font-medium text-slate-700">Department: <span data-locked-department>{{ $customerRelationsDepartment?->name ?? 'Unavailable' }}</span> <span class="font-normal text-slate-500">(automatically assigned)</span></p>
                    <p class="mt-1 text-sm text-rose-700">@error('department_id'){{ $message }}@enderror</p>
                </div>
            </fieldset>
            <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                <a href="{{ route('staff.index') }}" class="inline-flex min-h-10 items-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700">Cancel</a>
                <x-ui.button>Create account</x-ui.button>
            </div>
        </form>
    </x-ui.card>
</div>
@endsection
