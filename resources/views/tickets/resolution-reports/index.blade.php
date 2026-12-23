@extends('layouts.super-admin')
@section('content')
<section class="mx-auto max-w-5xl space-y-5">
    <a href="{{ route('tickets.show', $ticket) }}" class="text-sm font-semibold text-blue-700">Back to ticket</a>
    <header><p class="font-mono text-sm">{{ $ticket->public_reference }}</p><h1 class="text-3xl font-bold text-slate-900">Resolution report history</h1><p class="mt-1 text-sm text-slate-600">Each submission is retained as a separate revision.</p></header>
    @if(session('status'))<p role="status" class="rounded bg-emerald-50 p-3 text-emerald-800">{{ session('status') }}</p>@endif
    @if($canSubmitReports)
        <a href="{{ route('tickets.resolution-reports.create', $ticket) }}" class="inline-flex rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white">Submit new revision</a>
    @endif
    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
            <thead class="bg-slate-50"><tr><th class="px-4 py-3">Revision</th><th class="px-4 py-3">State</th><th class="px-4 py-3">Submitted by</th><th class="px-4 py-3">Submitted</th><th class="px-4 py-3">Report</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @forelse($reports as $report)
                <tr>
                    <td class="px-4 py-3">v{{ $report->version_number }} @if($loop->first)<span class="ml-2 rounded bg-blue-50 px-2 py-1 text-xs font-semibold text-blue-800">Latest</span>@endif</td>
                    <td class="px-4 py-3">{{ str($report->state->value)->title() }}</td>
                    <td class="px-4 py-3">{{ $report->submitter->name }}</td>
                    <td class="px-4 py-3">{{ $report->submitted_at }}</td>
                    <td class="px-4 py-3"><a href="{{ route('tickets.resolution-reports.show', [$ticket, $report]) }}" class="font-semibold text-blue-700">View report</a></td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">No resolution reports have been submitted.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
