@extends('layouts.super-admin')
@section('title', 'Customer Relations Dashboard')
@section('content')
<div class="mx-auto max-w-7xl space-y-8">
    <header><p class="text-sm font-semibold text-indigo-700">Customer Relations workspace</p><h2 class="mt-1 text-3xl font-bold tracking-tight text-slate-950">Review and communication overview</h2><p class="mt-2 text-sm text-slate-600">{{ $department?->name }} · Cross-department review workspace.</p></header>
    <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">@foreach($workspaceRoutes as [$label, $routeName, $description])<a href="{{ route($routeName) }}" class="rounded-xl border border-slate-200 bg-white p-5 transition hover:border-indigo-300 hover:shadow-sm"><h3 class="font-semibold text-slate-950">{{ $label }}</h3><p class="mt-2 text-sm text-slate-600">{{ $description }}</p></a>@endforeach</section>
    @include('system-history.recent-activity')
    <x-ui.card><x-ui.empty-state title="Phase 2 workflows are not available yet" description="Review queues, completion submissions, Resolution Reports, customer communication, and assigned events require the Phase 2 operational data models. No records or counts are fabricated." /></x-ui.card>
</div>
@endsection
