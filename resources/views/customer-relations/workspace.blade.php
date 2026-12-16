@extends('layouts.super-admin')
@section('title', $title)
@section('content')
<div class="mx-auto max-w-7xl space-y-6">
    <header><p class="text-sm font-semibold text-indigo-700">Customer Relations workspace</p><h2 class="mt-1 text-3xl font-bold tracking-tight text-slate-950">{{ $title }}</h2><p class="mt-2 text-sm text-slate-600">{{ $description }}</p></header>
    @if($isDashboard)
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">@foreach ($workspaceRoutes as [$label,$routeName,$description,$scope]) @can('access-cr-scope', $scope)<a href="{{ route($routeName) }}" class="rounded-xl border border-slate-200 bg-white p-5 font-semibold hover:border-indigo-300">{{ $label }}<span class="mt-2 block text-sm font-normal text-slate-500">{{ $description }}</span></a>@endcan @endforeach</div>
    @endif
    <x-ui.card><x-ui.empty-state title="No Phase 2 records available" description="This workspace is ready for the ticket and review workflows. There are no operational records to display yet, and no approval, return, or communication actions are enabled." /></x-ui.card>
</div>
@endsection
