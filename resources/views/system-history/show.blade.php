@extends('layouts.super-admin')

@section('title', 'System History Event')

@section('content')
<div class="mx-auto max-w-4xl space-y-6">
    <a href="{{ route('system-history.index') }}" class="text-sm font-semibold text-indigo-700 hover:text-indigo-900">← Unified System History</a>
    <header><p class="text-sm font-semibold text-indigo-700">{{ str($event->event_domain)->replace('_', ' ')->title() }}</p><h2 class="mt-1 text-3xl font-bold tracking-tight text-slate-950">{{ str($event->event_type)->replace('.', ' · ')->replace('_', ' ')->title() }}</h2><p class="mt-2 text-sm text-slate-600">{{ $presenter->summary($event) }}</p></header>

    <x-ui.card class="overflow-hidden">
        <dl class="divide-y divide-slate-100">
            <div class="grid gap-1 px-5 py-4 sm:grid-cols-3"><dt class="text-sm font-medium text-slate-500">Occurred</dt><dd class="text-sm text-slate-900 sm:col-span-2">{{ $event->occurred_at->timezone('Asia/Manila')->format('F j, Y · g:i:s A') }} Asia/Manila</dd></div>
            <div class="grid gap-1 px-5 py-4 sm:grid-cols-3"><dt class="text-sm font-medium text-slate-500">Actor</dt><dd class="text-sm text-slate-900 sm:col-span-2">{{ $event->actor_snapshot['name'] ?? $event->actor_snapshot['label'] ?? 'System' }}@if(!empty($event->actor_snapshot['role']))<span class="block text-xs text-slate-500">{{ str($event->actor_snapshot['role'])->replace('_', ' ')->title() }}</span>@endif</dd></div>
            <div class="grid gap-1 px-5 py-4 sm:grid-cols-3"><dt class="text-sm font-medium text-slate-500">Subject</dt><dd class="text-sm text-slate-900 sm:col-span-2">{{ $event->subject_snapshot['name'] ?? '—' }}@if(!empty($event->subject_snapshot['role']))<span class="block text-xs text-slate-500">{{ str($event->subject_snapshot['role'])->replace('_', ' ')->title() }}</span>@endif</dd></div>
            <div class="grid gap-1 px-5 py-4 sm:grid-cols-3"><dt class="text-sm font-medium text-slate-500">Department</dt><dd class="text-sm text-slate-900 sm:col-span-2">{{ $event->department_snapshot['name'] ?? '—' }}@if(!empty($event->department_snapshot['code']))<span class="block text-xs text-slate-500">{{ $event->department_snapshot['code'] }}</span>@endif</dd></div>
            @if($event->previous_department_snapshot || $event->new_department_snapshot)
                <div class="grid gap-1 px-5 py-4 sm:grid-cols-3"><dt class="text-sm font-medium text-slate-500">Transfer attribution</dt><dd class="text-sm text-slate-900 sm:col-span-2">{{ $event->previous_department_snapshot['name'] ?? 'Unavailable' }} → {{ $event->new_department_snapshot['name'] ?? 'Unavailable' }}</dd></div>
            @endif
        </dl>
    </x-ui.card>

    @if($presenter->details($event) !== [])
        <x-ui.card class="p-5 sm:p-6"><h3 class="font-semibold text-slate-950">Safe event details</h3><dl class="mt-4 divide-y divide-slate-100">@foreach($presenter->details($event) as [$label, $value])<div class="grid gap-1 py-3 sm:grid-cols-3"><dt class="text-sm font-medium text-slate-500">{{ $label }}</dt><dd class="text-sm text-slate-900 sm:col-span-2">{{ $value }}</dd></div>@endforeach</dl></x-ui.card>
    @endif

    <x-ui.card class="p-5 sm:p-6"><h3 class="font-semibold text-slate-950">Source</h3><p class="mt-2 text-sm text-slate-600">{{ str($event->source_type ?? 'system')->replace('_', ' ')->title() }} record</p></x-ui.card>
</div>
@endsection
