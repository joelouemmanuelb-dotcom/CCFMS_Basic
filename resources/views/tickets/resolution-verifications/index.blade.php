@extends('layouts.super-admin')
@section('content')
<section class="mx-auto max-w-6xl space-y-5">
    <header><h1 class="text-3xl font-bold text-slate-900">Resolution verification queue</h1><p class="mt-1 text-sm text-slate-600">Current report revisions for tickets where you have active review and verification grants.</p></header>
    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
            <thead class="bg-slate-50"><tr><th class="px-4 py-3">Ticket</th><th class="px-4 py-3">Department</th><th class="px-4 py-3">Revision</th><th class="px-4 py-3">Verification state</th><th class="px-4 py-3">Submitted by</th><th class="px-4 py-3">Submitted</th><th class="px-4 py-3">Review</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @forelse($reports as $report)
                <tr>
                    <td class="px-4 py-3 font-mono">{{ $report->ticket->public_reference }}</td>
                    <td class="px-4 py-3">{{ $report->ticket->assignedDepartment?->name ?? 'Unassigned' }}</td>
                    <td class="px-4 py-3">v{{ $report->version_number }}</td>
                    @php($latestVerification = $report->verifications->last())
                    @php($verificationIsStale = $latestVerification && $report->ticket->events->count() > $latestVerification->reopened_event_count)
                    <td class="px-4 py-3">{{ $verificationIsStale ? 'Stale after reopening' : ($latestVerification ? str($latestVerification->decision->value)->replace('_', ' ')->title() : 'Awaiting verification') }}</td>
                    <td class="px-4 py-3">{{ $report->submitter->name }}</td>
                    <td class="px-4 py-3">{{ $report->submitted_at }}</td>
                    <td class="px-4 py-3"><a class="font-semibold text-blue-700" href="{{ route('tickets.resolution-reports.show', [$report->ticket, $report]) }}">Review current report</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">No current reports are available for verification.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $reports->links() }}
</section>
@endsection
