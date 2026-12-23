@extends('layouts.app')

@section('content')
<section class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
    <div><h1 class="text-2xl font-semibold text-slate-900">Historical tickets</h1><p class="mt-1 text-sm text-slate-600">Completed tickets retained for authorized organizational history.</p></div>
    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="min-w-full divide-y divide-slate-200 text-sm"><thead><tr><th class="px-4 py-3 text-left">Reference</th><th class="px-4 py-3 text-left">Status</th><th class="px-4 py-3 text-left">Department</th><th class="px-4 py-3 text-left">Archived</th></tr></thead><tbody class="divide-y divide-slate-100">
        @forelse ($tickets as $ticket)<tr><td class="px-4 py-3"><a class="text-indigo-700 underline" href="{{ route('tickets.show', $ticket) }}">{{ $ticket->public_reference }}</a></td><td class="px-4 py-3">{{ str($ticket->status->value)->replace('_', ' ')->title() }}</td><td class="px-4 py-3">{{ $ticket->assignedDepartment?->name ?? 'Unassigned' }}</td><td class="px-4 py-3">{{ $ticket->archived_at->timezone('Asia/Manila')->format('Y-m-d H:i') }}</td></tr>@empty<tr><td colspan="4" class="px-4 py-8 text-center">No historical tickets.</td></tr>@endforelse
        </tbody></table>
    </div>{{ $tickets->links() }}
</section>
@endsection
