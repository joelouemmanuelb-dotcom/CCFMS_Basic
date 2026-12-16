@extends('layouts.super-admin')

@section('title', 'Pending Events')

@section('content')
<div class="mx-auto max-w-7xl space-y-7">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-sm font-semibold text-indigo-700">Operations</p>
            <h2 class="mt-1 text-3xl font-bold tracking-tight text-slate-950">Pending Events</h2>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-600">Review customer complaints, service requests, inquiries, and other operational matters.</p>
        </div>
        <a href="{{ route('dashboard') }}" class="text-sm font-semibold text-indigo-700 hover:text-indigo-900">Back to dashboard</a>
    </header>

    <x-ui.card class="overflow-hidden">
        <x-ui.empty-state
            title="Operational event intake is not available yet"
            description="Pending Events will appear here after the ticket and customer intake domain is implemented. Staff governance requests are managed separately."
        />
        <div class="border-t border-slate-100 px-5 py-4 sm:px-6">
            <a href="{{ route('governance-requests.index') }}" class="text-sm font-semibold text-indigo-700 hover:text-indigo-900">Open Governance Requests</a>
            <span class="ml-2 text-sm text-slate-500">for staff promotion and recommendation workflows.</span>
        </div>
    </x-ui.card>
</div>
@endsection
