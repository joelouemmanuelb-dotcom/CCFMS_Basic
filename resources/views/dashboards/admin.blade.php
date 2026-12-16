@extends('layouts.super-admin')
@section('title', 'Admin Dashboard')
@section('content')
<div class="mx-auto max-w-7xl space-y-8">
    <header><p class="text-sm font-semibold text-indigo-700">System operations</p><h2 class="mt-1 text-3xl font-bold tracking-tight text-slate-950">Admin dashboard</h2><p class="mt-2 text-sm text-slate-600">System-wide staff and department overview.</p></header>
    <section class="grid gap-4 sm:grid-cols-2"><x-ui.card class="p-5"><p class="text-sm text-slate-600">Total staff</p><p class="mt-2 text-3xl font-bold">{{ number_format($totalStaff) }}</p></x-ui.card><x-ui.card class="p-5"><p class="text-sm text-slate-600">Active staff</p><p class="mt-2 text-3xl font-bold text-emerald-700">{{ number_format($activeStaff) }}</p></x-ui.card></section>
    <x-ui.card class="overflow-hidden"><div class="border-b border-slate-100 px-5 py-4"><h3 class="font-semibold">Departments</h3><p class="mt-1 text-sm text-slate-500">Current staff counts across all departments.</p></div><div class="divide-y divide-slate-100">@forelse($departments as $department)<div class="flex items-center justify-between gap-4 px-5 py-4"><div><p class="font-medium">{{ $department->name }}</p><p class="text-sm text-slate-500">{{ $department->code }}</p></div><span class="text-sm text-slate-600">{{ $department->staff_count }} staff</span></div>@empty<x-ui.empty-state title="No departments" description="Department records will appear here when configured." />@endforelse</div></x-ui.card>
    <div class="grid gap-4 sm:grid-cols-2"><a class="rounded-xl border border-slate-200 bg-white p-5 hover:border-indigo-300" href="{{ route('staff.index') }}"><span class="font-semibold">Staff overview</span><p class="mt-1 text-sm text-slate-500">View and manage ordinary staff within your permissions.</p></a><a class="rounded-xl border border-slate-200 bg-white p-5 hover:border-indigo-300" href="{{ route('governance-requests.index') }}"><span class="font-semibold">Promotion requests</span><p class="mt-1 text-sm text-slate-500">Submit Admin promotion requests and Super Admin recommendations.</p></a></div>
    @include('system-history.recent-activity')
    <x-ui.card><x-ui.empty-state title="Operational records are not available yet" description="Ticket intake, reports, and customer communications depend on Phase 2 data models." /></x-ui.card>
</div>
@endsection
