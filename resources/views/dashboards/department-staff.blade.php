@extends('layouts.super-admin')
@section('title', 'Department Dashboard')
@section('content')
<div class="mx-auto max-w-7xl space-y-8">
    <header><p class="text-sm font-semibold text-indigo-700">Department workspace</p><h2 class="mt-1 text-3xl font-bold tracking-tight text-slate-950">{{ $department?->name ?? 'Department' }}</h2><p class="mt-2 text-sm text-slate-600">Your current department workspace and authorized operational overview.</p></header>
    <section class="grid gap-4 sm:grid-cols-2"><x-ui.card class="p-5"><p class="text-sm text-slate-600">Current department</p><p class="mt-2 text-xl font-semibold">{{ $department?->name ?? 'Unassigned' }}</p><p class="mt-1 text-sm text-slate-500">{{ $department?->code }}</p></x-ui.card><x-ui.card class="p-5"><p class="text-sm text-slate-600">Active department staff</p><p class="mt-2 text-3xl font-bold">{{ number_format($departmentStaffCount) }}</p></x-ui.card></section>
    @if($department?->is_customer_relations)
        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">@foreach($crScopes as [$label,$routeName,$scope]) @can('access-cr-scope', $scope)<a class="rounded-xl border border-indigo-200 bg-white p-5 font-semibold hover:border-indigo-400" href="{{ route($routeName) }}">{{ $label }}<span class="mt-2 block text-sm font-normal text-slate-500">Explicitly granted Customer Relations scope</span></a>@endcan @endforeach</section>
    @endif
    @include('system-history.recent-activity')
    <x-ui.card><x-ui.empty-state title="No assigned work yet" description="Task assignments and operational activity will appear when Phase 2 ticket workflows are available." /></x-ui.card>
</div>
@endsection
