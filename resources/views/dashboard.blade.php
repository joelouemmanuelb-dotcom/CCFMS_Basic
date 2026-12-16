@extends('layouts.super-admin')

@section('title', 'Super Admin Dashboard')

@section('content')
    <div class="mx-auto max-w-7xl">
        <header class="mb-8 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-sm font-semibold text-indigo-700">Super Admin</p>
                <h2 class="mt-1 text-3xl font-bold tracking-tight text-slate-950">Dashboard overview</h2>
                <p class="mt-2 text-sm text-slate-600">Staff, departments, and governance activity across CCFMS.</p>
            </div>
            <a href="{{ route('staff.index') }}" class="inline-flex items-center justify-center rounded-lg bg-indigo-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-800">Manage staff</a>
        </header>

        <section aria-label="Account and governance statistics" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ([
                ['label' => 'Total staff accounts', 'value' => $totalStaff, 'tone' => 'text-slate-950', 'accent' => 'border-slate-300'],
                ['label' => 'Active staff', 'value' => $activeStaff, 'tone' => 'text-emerald-700', 'accent' => 'border-emerald-300'],
                ['label' => 'Inactive staff', 'value' => $inactiveStaff, 'tone' => 'text-amber-700', 'accent' => 'border-amber-300'],
                ['label' => 'Departments', 'value' => $totalDepartments, 'tone' => 'text-indigo-700', 'accent' => 'border-indigo-300'],
            ] as $stat)
                <x-ui.card class="min-w-0 border-t-2 {{ $stat['accent'] }} p-5 transition-shadow hover:shadow-md">
                    <p class="text-sm font-medium text-slate-600">{{ $stat['label'] }}</p>
                    <p class="mt-3 text-3xl font-bold tabular-nums {{ $stat['tone'] }}">{{ number_format($stat['value']) }}</p>
                </x-ui.card>
            @endforeach
        </section>

        <div class="mt-8 grid gap-6 xl:grid-cols-[minmax(0,1.6fr)_minmax(18rem,0.8fr)]">
            @include('system-history.recent-activity')

            <x-ui.card aria-labelledby="quick-links-heading" class="p-5 sm:p-6">
                <h3 id="quick-links-heading" class="font-semibold text-slate-950">Quick access</h3>
                <p class="mt-1 text-sm text-slate-500">Open staff governance tools.</p>
                <div class="mt-5 space-y-3">
                    <a href="{{ route('staff.index') }}" class="block rounded-xl border border-slate-200 p-4 transition hover:border-indigo-300 hover:bg-indigo-50/50 focus:outline-none focus:ring-2 focus:ring-indigo-300">
                        <span class="block text-sm font-semibold text-slate-900">Staff Management</span>
                        <span class="mt-1 block text-sm text-slate-500">Accounts, roles, departments, and activation</span>
                    </a>
                    <a href="{{ route('governance-requests.index') }}" class="block rounded-xl border border-slate-200 p-4 transition hover:border-indigo-300 hover:bg-indigo-50/50 focus:outline-none focus:ring-2 focus:ring-indigo-300">
                        <span class="block text-sm font-semibold text-slate-900">Governance Requests</span>
                        <span class="mt-1 block text-sm text-slate-500">Review pending promotion requests and recommendations</span>
                    </a>
                </div>
            </x-ui.card>
        </div>

        <x-ui.card aria-labelledby="pending-events-heading" class="mt-6 min-w-0 overflow-hidden">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4 sm:px-6">
                <div>
                    <h3 id="pending-events-heading" class="font-semibold text-slate-950">Pending Events</h3>
                    <p class="mt-1 text-sm text-slate-500">Operational events that need attention</p>
                </div>
                <a href="{{ route('pending-events.index') }}" class="text-sm font-semibold text-indigo-700 hover:text-indigo-900">Open Pending Events</a>
            </div>
            <x-ui.empty-state title="No pending events" description="Operational events will appear here after customer intake is implemented." />
        </x-ui.card>
    </div>
@endsection
