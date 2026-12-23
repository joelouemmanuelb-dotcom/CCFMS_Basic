@extends('layouts.super-admin')
@section('content')
<section class="mx-auto max-w-4xl space-y-5">
    <a href="{{ route('tickets.resolution-reports.index', $ticket) }}" class="text-sm font-semibold text-blue-700">Back to report history</a>
    <header><p class="font-mono text-sm">{{ $ticket->public_reference }}</p><h1 class="text-3xl font-bold text-slate-900">Submit a resolution report</h1><p class="mt-1 text-sm text-slate-600">This creates a new immutable revision. Earlier reports remain available in the history.</p></header>
    <form method="post" action="{{ route('tickets.resolution-reports.store', $ticket) }}" class="space-y-4 rounded-xl border border-slate-200 bg-white p-6">
        @csrf
        <label class="block text-sm font-medium text-slate-700">Report content
            <textarea name="report_content" rows="12" maxlength="{{ (int) config('ticket-evidence.max_report_characters', 30000) }}" required class="mt-1 w-full rounded-lg border-slate-300">{{ old('report_content') }}</textarea>
        </label>
        @error('report_content')<p class="text-sm text-rose-700">{{ $message }}</p>@enderror
        <p class="text-xs text-slate-500">Report content is stored encrypted and is shown only to staff authorized to view this ticket's reports.</p>
        <button class="rounded-lg bg-blue-700 px-4 py-2 font-semibold text-white">Submit report revision</button>
    </form>
</section>
@endsection
