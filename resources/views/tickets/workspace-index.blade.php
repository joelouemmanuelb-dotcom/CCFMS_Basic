@extends('layouts.super-admin')
@section('content')
<section class="mx-auto max-w-7xl space-y-6">
    <header><h1 class="text-3xl font-bold text-slate-900">Ticket workspace</h1><p class="mt-1 text-sm text-slate-600">Tickets visible under your current staff authorization.</p></header>
    <form method="get" class="grid gap-3 rounded-xl border border-slate-200 bg-white p-4 md:grid-cols-3 lg:grid-cols-6">
        <label class="text-sm">Reference <input class="mt-1 w-full rounded border-slate-300" name="q" value="{{ request('q') }}" maxlength="40"></label>
        <label class="text-sm">Status <select class="mt-1 w-full rounded border-slate-300" name="status"><option value="">All</option>@foreach($statuses as $status)<option value="{{ $status->value }}" @selected(request('status')===$status->value)>{{ str($status->value)->replace('_',' ')->title() }}</option>@endforeach</select></label>
        <label class="text-sm">Priority <select class="mt-1 w-full rounded border-slate-300" name="priority"><option value="">All</option>@foreach($priorities as $priority)<option value="{{ $priority->value }}" @selected(request('priority')===$priority->value)>{{ $priority->name }}</option>@endforeach</select></label>
        <label class="text-sm">Department <select class="mt-1 w-full rounded border-slate-300" name="department_id"><option value="">All</option>@foreach($departments as $department)<option value="{{ $department->id }}" @selected((string)request('department_id')===(string)$department->id)>{{ $department->name }}</option>@endforeach</select></label>
        <label class="text-sm">Assignee ID <input class="mt-1 w-full rounded border-slate-300" name="assignee_id" inputmode="numeric" value="{{ request('assignee_id') }}"></label>
        <button class="self-end rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white">Filter</button>
    </form>
    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="min-w-full divide-y divide-slate-200 text-left text-sm"><thead class="bg-slate-50"><tr><th class="px-4 py-3">Reference</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Priority</th><th class="px-4 py-3">Department</th><th class="px-4 py-3">Assignee</th><th class="px-4 py-3">Submitted</th></tr></thead><tbody class="divide-y divide-slate-100">
        @forelse($tickets as $ticket)<tr><td class="px-4 py-3"><a class="font-mono font-semibold text-blue-700" href="{{ route('tickets.show',$ticket) }}">{{ $ticket->public_reference }}</a></td><td class="px-4 py-3">{{ str($ticket->status->value)->replace('_',' ')->title() }}</td><td class="px-4 py-3">{{ $ticket->priority->name }}</td><td class="px-4 py-3">{{ $ticket->assignedDepartment?->name ?? 'Unassigned' }}</td><td class="px-4 py-3">{{ $ticket->assignedStaff?->name ?? 'Unassigned' }}</td><td class="px-4 py-3">{{ $ticket->submitted_at->toDateString() }}</td></tr>@empty<tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No tickets match your access and filters.</td></tr>@endforelse
        </tbody></table>
    </div>
    {{ $tickets->links() }}
</section>
@endsection
