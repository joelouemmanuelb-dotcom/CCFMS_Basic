@extends('layouts.super-admin')

@section('title', 'Department Management')

@section('content')
<div class="mx-auto max-w-7xl space-y-7">
    <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-sm font-semibold text-blue-700">Organization</p>
            <h2 class="mt-1 text-3xl font-bold tracking-tight text-slate-950">Department management</h2>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-600">Maintain department names and codes. Deactivation keeps staff assignments and history intact.</p>
        </div>
        <a href="{{ route('dashboard') }}" class="text-sm font-semibold text-blue-700 hover:text-blue-900">Back to overview</a>
    </header>

    <section aria-label="Department counts" class="grid gap-4 sm:grid-cols-2">
        <x-ui.card class="p-5"><p class="text-sm font-medium text-slate-600">Active departments</p><p class="mt-2 text-3xl font-bold tabular-nums text-emerald-700">{{ number_format($activeCount) }}</p></x-ui.card>
        <x-ui.card class="p-5"><p class="text-sm font-medium text-slate-600">Inactive departments</p><p class="mt-2 text-3xl font-bold tabular-nums text-slate-700">{{ number_format($inactiveCount) }}</p></x-ui.card>
    </section>

    <x-ui.card class="overflow-hidden" aria-labelledby="create-department-heading">
        <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
            <h3 id="create-department-heading" class="font-semibold text-slate-950">Add department</h3>
            <p class="mt-1 text-sm text-slate-500">New departments start active and can be assigned to staff.</p>
        </div>
        <form id="department-create-form" method="post" action="{{ route('departments.store') }}" class="grid gap-4 p-5 sm:grid-cols-[minmax(0,1fr)_minmax(12rem,0.6fr)_auto] sm:items-end sm:p-6">
            @csrf
            <input type="hidden" name="duplicate_name_confirmation_token" value="" data-duplicate-name-confirmation-token>
            <label class="block text-sm font-medium text-slate-700">Department name
                <input id="department-name" name="name" value="{{ old('name') }}" required maxlength="255" autocomplete="off" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
            </label>
            <label class="block text-sm font-medium text-slate-700">Department code
                <input name="code" value="{{ old('code') }}" required maxlength="50" autocomplete="off" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm uppercase shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
            </label>
            <x-ui.button>Create department</x-ui.button>
        </form>
    </x-ui.card>

    @if (session('confirm_duplicate_department_name'))
        <dialog data-duplicate-name-dialog aria-labelledby="duplicate-department-name-title" aria-describedby="duplicate-department-name-description" class="m-auto w-[calc(100%-2rem)] max-w-lg rounded-2xl border border-slate-200 bg-white p-0 text-slate-900 shadow-2xl">
            <div class="p-5 sm:p-6">
                <h2 id="duplicate-department-name-title" class="text-xl font-bold tracking-tight text-slate-950">Department Name Already Exists</h2>
                <p id="duplicate-department-name-description" class="mt-3 text-sm leading-6 text-slate-600">A department with this name already exists. Creating another department with the same name may cause confusion when identifying departments.</p>
                <p class="mt-3 text-sm font-semibold text-slate-800">Are you sure you want to proceed?</p>
                <div class="mt-6 flex flex-col-reverse justify-end gap-3 sm:flex-row">
                    <x-ui.button type="button" variant="secondary" data-duplicate-name-cancel>Cancel</x-ui.button>
                    <x-ui.button type="submit" form="department-create-form" data-duplicate-name-proceed data-confirmation-token="{{ session('duplicate_department_confirmation_token') }}">Proceed Anyway</x-ui.button>
                </div>
            </div>
        </dialog>
    @endif

    <x-ui.card class="overflow-hidden" aria-labelledby="department-list-heading">
        <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
            <h3 id="department-list-heading" class="font-semibold text-slate-950">Departments</h3>
            <p class="mt-1 text-sm text-slate-500">{{ $departments->total() }} {{ Str::plural('record', $departments->total()) }} · Deactivated records are retained.</p>
        </div>
        <form method="get" action="{{ route('departments.index') }}" class="grid gap-3 border-b border-slate-100 p-5 sm:grid-cols-[minmax(0,1fr)_12rem_auto_auto] sm:items-end sm:px-6">
            <label class="block text-sm font-medium text-slate-700">Search
                <input name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Department name or code" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
            </label>
            <label class="block text-sm font-medium text-slate-700">Status
                <select name="status" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
                    <option value="all" @selected(($filters['status'] ?? 'all') === 'all')>All statuses</option>
                    <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                    <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option>
                </select>
            </label>
            <x-ui.button>Apply filters</x-ui.button>
            <a href="{{ route('departments.index') }}" class="inline-flex min-h-10 items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Clear filters</a>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[620px] border-collapse text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr><th scope="col" class="px-5 py-3 font-semibold">Department</th><th scope="col" class="px-5 py-3 font-semibold">Code</th><th scope="col" class="px-5 py-3 font-semibold">Staff</th><th scope="col" class="px-5 py-3 font-semibold">Status</th><th scope="col" class="px-5 py-3 font-semibold">Actions</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($departments as $department)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-5 py-4 font-semibold text-slate-900">{{ $department->name }}</td>
                            <td class="px-5 py-4 font-mono text-xs text-slate-600">{{ $department->code }}</td>
                            <td class="px-5 py-4 text-slate-600">{{ $department->staff_count }}</td>
                            <td class="px-5 py-4"><x-ui.badge :variant="$department->is_active ? 'success' : 'neutral'">{{ $department->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></td>
                            <td class="px-5 py-4">
                                <div class="flex flex-wrap items-center gap-2">
                                    <a href="{{ route('departments.edit', $department) }}" class="inline-flex min-h-9 items-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Edit</a>
                                    <form method="post" action="{{ route('departments.activation', $department) }}" onsubmit="return confirm('Are you sure you want to {{ $department->is_active ? 'deactivate' : 'activate' }} {{ $department->name }}? Existing staff assignments will be retained.');">
                                        @csrf @method('PATCH')
                                        <x-ui.button :variant="$department->is_active ? 'danger' : 'secondary'" class="min-h-9 px-3 py-2 text-xs">{{ $department->is_active ? 'Deactivate' : 'Activate' }}</x-ui.button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-ui.empty-state title="No departments found" description="Add a department or adjust the search and status filters." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-5 py-3">{{ $departments->links() }}</div>
    </x-ui.card>
</div>
@endsection
