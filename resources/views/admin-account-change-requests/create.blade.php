@extends('layouts.super-admin')

@section('title', 'Request Admin Account Changes')

@section('content')
<div class="mx-auto max-w-4xl space-y-7">
    <header>
        <a href="{{ route('staff.index') }}" class="text-sm font-semibold text-blue-700 hover:text-blue-900">Back to staff accounts</a>
        <p class="mt-4 text-sm font-semibold text-blue-700">Admin account governance</p>
        <h2 class="mt-1 text-3xl font-bold tracking-tight text-slate-950">Request changes for {{ $target->name }}</h2>
        <p class="mt-2 text-sm leading-6 text-slate-600">The account remains unchanged while this request is pending. A Super Admin must approve the proposed changes.</p>
    </header>

    <x-ui.card class="overflow-hidden">
        <form method="post" action="{{ route('staff.admin-change-requests.store', $target) }}" class="space-y-6 p-5 sm:p-6">
            @csrf
            <fieldset class="grid gap-4 sm:grid-cols-2">
                <legend class="mb-3 text-sm font-semibold text-slate-800">Requested identity and contact values</legend>
                <label class="block text-sm font-medium text-slate-700">Employee ID
                    <input name="employee_id" value="{{ old('employee_id', $values['employee_id']) }}" required maxlength="255" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                    @error('employee_id')<span class="mt-1 block text-sm text-rose-700">{{ $message }}</span>@enderror
                </label>
                <label class="block text-sm font-medium text-slate-700">Full name
                    <input name="name" value="{{ old('name', $values['name']) }}" required maxlength="255" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                    @error('name')<span class="mt-1 block text-sm text-rose-700">{{ $message }}</span>@enderror
                </label>
                <label class="block text-sm font-medium text-slate-700">Username
                    <input name="username" value="{{ old('username', $values['username']) }}" required maxlength="255" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                    @error('username')<span class="mt-1 block text-sm text-rose-700">{{ $message }}</span>@enderror
                </label>
                <label class="block text-sm font-medium text-slate-700">Email
                    <input name="email" type="email" value="{{ old('email', $values['email']) }}" required maxlength="255" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                    @error('email')<span class="mt-1 block text-sm text-rose-700">{{ $message }}</span>@enderror
                </label>
            </fieldset>

            <label class="block text-sm font-medium text-slate-700">Department
                <select name="department_id" required class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                    @if ($target->department && (! $target->department->is_active || $target->department->isUnmarkedCustomerRelationsDuplicate()))
                        <option value="{{ $target->department->id }}">{{ $target->department->name }} (current assignment{{ $target->department->is_active ? ', unmarked duplicate' : ', inactive' }})</option>
                    @endif
                    @foreach ($departments as $department)
                        <option value="{{ $department->id }}" @selected((string) old('department_id', $values['department_id']) === (string) $department->id)>{{ $department->name }}</option>
                    @endforeach
                </select>
                @error('department_id')<span class="mt-1 block text-sm text-rose-700">{{ $message }}</span>@enderror
            </label>

            <label class="block text-sm font-medium text-slate-700">Reason
                <textarea name="reason" required minlength="10" maxlength="5000" rows="4" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">{{ old('reason') }}</textarea>
                @error('reason')<span class="mt-1 block text-sm text-rose-700">{{ $message }}</span>@enderror
            </label>

            <div class="flex flex-wrap justify-end gap-2 border-t border-slate-100 pt-4">
                <a href="{{ route('admin-account-change-requests.index') }}" class="inline-flex min-h-10 items-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700">My requests</a>
                <x-ui.button>Submit for Super Admin review</x-ui.button>
            </div>
        </form>
    </x-ui.card>
</div>
@endsection
