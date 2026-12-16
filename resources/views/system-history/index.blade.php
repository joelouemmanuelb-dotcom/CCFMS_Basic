@extends('layouts.super-admin')

@section('title', 'Unified System History')

@section('content')
<div class="mx-auto max-w-7xl space-y-6">
    <header>
        <p class="text-sm font-semibold text-indigo-700">System records</p>
        <h2 class="mt-1 text-3xl font-bold tracking-tight text-slate-950">Unified System History</h2>
        <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">Authorized operational events with historical actor and department attribution. Private account changes remain in Private Account History.</p>
    </header>

    @if (! $available)
        <x-ui.card class="p-6"><x-ui.empty-state title="History storage is not available" description="The system history schema has not been deployed yet." /></x-ui.card>
    @else
        <x-ui.card class="p-5 sm:p-6">
            <form method="get" action="{{ route('system-history.index') }}" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <label class="text-sm font-medium text-slate-700 lg:col-span-2">Search
                    <input name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Event, actor, or subject" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                </label>
                <label class="text-sm font-medium text-slate-700">Category
                    <select name="domain" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"><option value="">All authorized categories</option>@foreach($domains as $domain)<option value="{{ $domain }}" @selected(($filters['domain'] ?? '') === $domain)>{{ str($domain)->replace('_', ' ')->title() }}</option>@endforeach</select>
                </label>
                <label class="text-sm font-medium text-slate-700">Event type
                    <select name="type" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"><option value="">All authorized event types</option>@foreach($eventTypes as $type)<option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ str($type)->replace('.', ' · ')->replace('_', ' ')->title() }}</option>@endforeach</select>
                </label>
                <label class="text-sm font-medium text-slate-700">Department
                    <select name="department_id" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"><option value="">All authorized departments</option>@foreach($departmentOptions as $department)<option value="{{ $department->id }}" @selected((string) ($filters['department_id'] ?? '') === (string) $department->id)>{{ $department->name }} ({{ $department->code }})</option>@endforeach</select>
                </label>
                @if(in_array(auth()->user()->role, [\App\Enums\StaffRole::Admin, \App\Enums\StaffRole::SuperAdmin], true))
                    <label class="text-sm font-medium text-slate-700">Actor account ID
                        <input type="number" min="1" name="actor_id" value="{{ $filters['actor_id'] ?? '' }}" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                    </label>
                    <label class="text-sm font-medium text-slate-700">Subject account ID
                        <input type="number" min="1" name="subject_id" value="{{ $filters['subject_id'] ?? '' }}" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                    </label>
                @endif
                <label class="text-sm font-medium text-slate-700">From (Manila time)
                    <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                </label>
                <label class="text-sm font-medium text-slate-700">To (Manila time)
                    <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                </label>
                <div class="flex items-end gap-3 sm:col-span-2 lg:col-span-4">
                    <x-ui.button>Apply filters</x-ui.button>
                    <a href="{{ route('system-history.index') }}" class="rounded-lg px-3 py-2.5 text-sm font-semibold text-slate-600 hover:bg-slate-100">Clear</a>
                </div>
            </form>
        </x-ui.card>

        <x-ui.card class="overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-4 sm:px-6">
                <div><h3 class="font-semibold text-slate-950">Operational events</h3><p class="mt-1 text-sm text-slate-500">{{ number_format($events->total()) }} authorized results · Times shown in Asia/Manila</p></div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[900px] border-collapse text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3 font-semibold">Date and time</th><th class="px-5 py-3 font-semibold">Event</th><th class="px-5 py-3 font-semibold">Category</th><th class="px-5 py-3 font-semibold">Actor</th><th class="px-5 py-3 font-semibold">Subject</th><th class="px-5 py-3 font-semibold">Department</th><th class="px-5 py-3 font-semibold"><span class="sr-only">Details</span></th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($events as $event)
                            <tr class="align-top hover:bg-slate-50/70">
                                <td class="whitespace-nowrap px-5 py-4 text-slate-600">{{ $event->occurred_at->timezone('Asia/Manila')->format('M j, Y · g:i A') }}</td>
                                <td class="px-5 py-4"><p class="font-semibold text-slate-900">{{ str($event->event_type)->replace('.', ' · ')->replace('_', ' ')->title() }}</p><p class="mt-1 max-w-sm text-slate-600">{{ $presenter->summary($event) }}</p></td>
                                <td class="px-5 py-4 text-slate-600">{{ str($event->event_domain)->replace('_', ' ')->title() }}</td>
                                <td class="px-5 py-4 text-slate-700">{{ $event->actor_snapshot['name'] ?? $event->actor_snapshot['label'] ?? 'System' }}</td>
                                <td class="px-5 py-4 text-slate-700">{{ $event->subject_snapshot['name'] ?? '—' }}</td>
                                <td class="px-5 py-4 text-slate-700">{{ $event->department_snapshot['name'] ?? '—' }}@if(!empty($event->department_snapshot['code']))<span class="block text-xs text-slate-500">{{ $event->department_snapshot['code'] }}</span>@endif</td>
                                <td class="px-5 py-4"><a href="{{ route('system-history.show', $event->id) }}" class="font-semibold text-indigo-700 hover:text-indigo-900">Details<span class="sr-only"> for event {{ $event->id }}</span></a></td>
                            </tr>
                        @empty
                            <tr><td colspan="7"><x-ui.empty-state title="No matching history" description="No authorized events match these filters. Adjust the filters or check back after operational activity is recorded." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="border-t border-slate-100 px-5 py-3">{{ $events->links() }}</div>
        </x-ui.card>
    @endif
</div>
@endsection
