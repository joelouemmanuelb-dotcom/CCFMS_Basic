@extends('layouts.super-admin')
@section('content')
<section class="mx-auto max-w-5xl space-y-5">
    <a href="{{ route('tickets.resolution-reports.index', $ticket) }}" class="text-sm font-semibold text-blue-700">Back to report history</a>
    @if(session('status'))<p role="status" class="rounded bg-emerald-50 p-3 text-emerald-800">{{ session('status') }}</p>@endif
    <header><p class="font-mono text-sm">{{ $ticket->public_reference }}</p><h1 class="text-3xl font-bold text-slate-900">Resolution report v{{ $report->version_number }} @if($report->version_number === $latestVersion)<span class="ml-2 rounded bg-blue-50 px-2 py-1 text-sm text-blue-800">Latest</span>@endif</h1><p class="mt-1 text-sm text-slate-600">{{ str($report->state->value)->title() }} · Submitted by {{ $report->submitter->name }} · {{ $report->submitted_at }}</p></header>

    <article class="rounded-xl border border-slate-200 bg-white p-6">
        <h2 class="font-semibold">Report</h2>
        <p class="mt-3 whitespace-pre-wrap break-words">{{ $report->report_content }}</p>
    </article>

    <section class="space-y-4 rounded-xl border border-slate-200 bg-white p-6">
        <header><h2 class="text-xl font-semibold">Verification history</h2><p class="text-sm text-slate-600">Each decision applies only to the report revision shown above.</p></header>
        <p class="rounded bg-slate-50 p-3 text-sm font-medium text-slate-800">Current verification state:
            @if(!$isCurrentReport) Superseded by a newer report revision
            @elseif($verificationIsStale) Stale after ticket reopening
            @elseif($latestDecision) {{ str($latestDecision->decision->value)->replace('_', ' ')->title() }}
            @else Awaiting verification
            @endif
        </p>
        @if(!$isCurrentReport)
            <p class="rounded bg-amber-50 p-3 text-amber-900">A newer report revision exists. This revision cannot be used to resolve the ticket.</p>
        @elseif($verificationIsStale)
            <p class="rounded bg-amber-50 p-3 text-amber-900">The previous verification is stale because the ticket was reopened afterward.</p>
        @endif
        @if($verificationHistory->isEmpty())
            <p class="text-sm text-slate-500">No verification decision has been recorded for this revision.</p>
        @else
            <ol class="space-y-4">
                @foreach($verificationHistory as $verification)
                    <li class="border-l-2 border-slate-200 pl-4">
                        <p class="font-semibold">{{ str($verification->decision->value)->replace('_', ' ')->title() }}</p>
                        <p class="text-sm text-slate-600">{{ $verification->verifier->name }} · {{ $verification->decided_at }}</p>
                        @if($verification->decision_reason)
                            <p class="mt-2 whitespace-pre-wrap break-words text-sm">{{ $verification->decision_reason }}</p>
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif
        @if($canVerifyResolution)
            <form method="post" action="{{ route('tickets.resolution-reports.verification.store', [$ticket, $report]) }}" class="space-y-3 border-t border-slate-200 pt-4">
                @csrf
                <input type="hidden" name="expected_latest_decision_id" value="{{ $expectedLatestDecisionId }}">
                <label class="block text-sm font-medium">Decision
                    <select name="decision" required class="mt-1 block w-full rounded border border-slate-300 p-2">
                        <option value="">Choose a decision</option>
                        <option value="verified">Verified</option>
                        <option value="changes_requested">Changes requested</option>
                        <option value="rejected">Rejected</option>
                    </select>
                </label>
                <label class="block text-sm font-medium">Reason (required for changes requested or rejected)
                    <textarea name="decision_reason" rows="4" maxlength="5000" class="mt-1 block w-full rounded border border-slate-300 p-2">{{ old('decision_reason') }}</textarea>
                </label>
                @error('decision')<p class="text-sm text-rose-700">{{ $message }}</p>@enderror
                @error('decision_reason')<p class="text-sm text-rose-700">{{ $message }}</p>@enderror
                @error('confirmation')<p class="text-sm text-rose-700">{{ $message }}</p>@enderror
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirmation" value="1" required class="mt-1">I confirm this decision applies to report revision v{{ $report->version_number }}.</label>
                <button class="rounded-lg bg-blue-700 px-4 py-2 font-semibold text-white">Record verification decision</button>
            </form>
        @endif
    </section>

    <section class="space-y-4 rounded-xl border border-slate-200 bg-white p-6">
        <header><h2 class="text-xl font-semibold">Private evidence</h2><p class="text-sm text-slate-600">Files are available through an authorized download action and are not published as direct URLs.</p></header>
        <ul class="divide-y divide-slate-100">
            @forelse($report->evidence as $evidence)
                <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div><p class="font-medium">Evidence {{ $evidence->id }} · {{ strtoupper($evidence->file_extension) }}</p><p class="text-xs text-slate-500">{{ $evidence->mime_type }} · {{ number_format($evidence->byte_size) }} bytes · Uploaded by {{ $evidence->uploader->name }} · {{ $evidence->uploaded_at }}</p></div>
                    <a href="{{ route('tickets.resolution-reports.evidence.download', [$ticket, $report, $evidence]) }}" class="rounded border border-slate-300 px-3 py-2 text-sm font-semibold text-blue-700">Download evidence</a>
                </li>
            @empty
                <li class="py-3 text-sm text-slate-500">No evidence is attached to this revision.</li>
            @endforelse
        </ul>
        @if($canManageReports)
            <form method="post" enctype="multipart/form-data" action="{{ route('tickets.resolution-reports.evidence.store', [$ticket, $report]) }}" class="space-y-3 border-t border-slate-200 pt-4">
                @csrf
                <label class="block text-sm font-medium text-slate-700">Upload PDF, PNG, or JPEG evidence
                    <input type="file" name="evidence" required accept=".pdf,.png,.jpg,.jpeg,application/pdf,image/png,image/jpeg" class="mt-1 block w-full rounded border border-slate-300 p-2">
                </label>
                @error('evidence')<p class="text-sm text-rose-700">{{ $message }}</p>@enderror
                <button class="rounded-lg bg-blue-700 px-4 py-2 font-semibold text-white">Upload private evidence</button>
            </form>
        @endif
    </section>

    @if($canSubmitReports)
        <a href="{{ route('tickets.resolution-reports.create', $ticket) }}" class="inline-flex rounded-lg bg-blue-700 px-4 py-2 font-semibold text-white">Submit next report revision</a>
    @endif
</section>
@endsection
