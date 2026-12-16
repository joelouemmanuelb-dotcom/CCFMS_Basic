@extends('layouts.super-admin')

@section('title', 'Staff Management')

@section('content')
<div class="mx-auto max-w-7xl space-y-7">
    <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-sm font-semibold text-blue-700">Administration</p>
            <h2 class="mt-1 text-3xl font-bold tracking-tight text-slate-950">Staff accounts</h2>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-600">Manage staff identities, roles, departments, and access.</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <p class="rounded-full border border-slate-200 bg-white px-3 py-1.5 text-sm text-slate-600">{{ number_format($staff->total()) }} {{ Str::plural('account', $staff->total()) }} shown</p>
            @if (auth()->user()->can('create-staff-accounts'))
                <a href="{{ route('staff.create') }}" class="inline-flex min-h-10 items-center justify-center rounded-lg bg-blue-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-blue-800">Add staff account</a>
            @endif
        </div>
    </header>

    <x-ui.card class="overflow-hidden" aria-labelledby="staff-table-heading">
        <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
            <h3 id="staff-table-heading" class="font-semibold text-slate-950">Staff directory</h3>
            <p class="mt-1 text-sm text-slate-500">Search and filter accounts, then open an account to make authorized changes.</p>
        </div>

        <form method="get" action="{{ route('staff.index') }}" class="grid gap-3 border-b border-slate-100 p-5 sm:grid-cols-[minmax(0,1fr)_12rem_12rem_auto_auto] sm:items-end sm:px-6">
            <label class="block text-sm font-medium text-slate-700">Search
                <input name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Name, employee ID, username, or email" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
            </label>
            <label class="block text-sm font-medium text-slate-700">Role
                <select name="role" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
                    <option value="all" @selected(($filters['role'] ?? 'all') === 'all')>All roles</option>
                    @foreach (\App\Enums\StaffRole::cases() as $role)
                        @if ($role !== \App\Enums\StaffRole::SuperAdmin || in_array(auth()->user()->role, [\App\Enums\StaffRole::Admin, \App\Enums\StaffRole::SuperAdmin], true))
                            <option value="{{ $role->value }}" @selected(($filters['role'] ?? '') === $role->value)>{{ $role->name }}</option>
                        @endif
                    @endforeach
                </select>
            </label>
            <label class="block text-sm font-medium text-slate-700">Status
                <select name="status" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
                    <option value="all" @selected(($filters['status'] ?? 'all') === 'all')>All statuses</option>
                    <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                    <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option>
                </select>
            </label>
            <x-ui.button>Apply filters</x-ui.button>
            <a href="{{ route('staff.index') }}" class="inline-flex min-h-10 items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Clear filters</a>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] border-collapse text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th scope="col" class="px-5 py-3 font-semibold">Staff member</th>
                        <th scope="col" class="px-5 py-3 font-semibold">Role</th>
                        <th scope="col" class="px-5 py-3 font-semibold">Department</th>
                        <th scope="col" class="px-5 py-3 font-semibold">Status</th>
                        <th scope="col" class="px-5 py-3 font-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($staff as $account)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-5 py-4">
                                <p class="font-semibold text-slate-900">{{ $account->name }}</p>
                                <p class="mt-1 text-xs text-slate-500">ID {{ $account->employee_id }} · {{ $account->username }} · {{ $account->email }}</p>
                            </td>
                            <td class="px-5 py-4"><x-ui.badge variant="info">{{ str($account->role->value)->replace('_', ' ')->title() }}</x-ui.badge></td>
                            <td class="px-5 py-4 text-slate-600">{{ $account->department?->name ?? 'No department' }}</td>
                            <td class="px-5 py-4"><x-ui.badge :variant="$account->is_active ? 'success' : 'warning'">{{ $account->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></td>
                            <td class="px-5 py-4">
                                @if (auth()->user()->is($account))
                                    <a href="{{ route('profile.show') }}" class="inline-flex min-h-9 items-center rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-800 hover:bg-blue-100">Open Profile</a>
                                @elseif (auth()->user()->role === \App\Enums\StaffRole::Admin && $account->role === \App\Enums\StaffRole::Admin)
                                    <a href="{{ route('staff.admin-change-requests.create', $account) }}" class="inline-flex min-h-9 items-center rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-900 hover:bg-amber-100">Request changes</a>
                                @elseif (auth()->user()->can('manage-staff-identity', $account))
                                    <a href="{{ route('staff.edit', $account) }}" class="inline-flex min-h-9 items-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Edit</a>
                                @else
                                    <span class="inline-flex min-h-9 items-center px-3 py-2 text-xs font-medium text-slate-500">View only</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-ui.empty-state title="No staff accounts found" description="Add a staff account or adjust the search and filters." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-5 py-3">{{ $staff->links() }}</div>
    </x-ui.card>
</div>
@endsection
