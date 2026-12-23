<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="referrer" content="no-referrer"><title>{{ $ticket->public_reference }} - {{ config('app.name') }}</title></head>
<body class="min-h-screen bg-slate-50 text-slate-900"><main class="mx-auto max-w-3xl space-y-5 px-4 py-10">
    <a href="{{ route('customer-tickets.index') }}" class="text-sm font-semibold text-blue-700">Back to your tickets</a>
    <section class="space-y-4 rounded-xl border border-slate-200 bg-white p-6">
        <p class="font-mono text-sm font-semibold">{{ $ticket->public_reference }}</p><h1 class="text-3xl font-bold">{{ $ticket->subject }}</h1>
        <dl class="grid gap-3 sm:grid-cols-2"><div><dt class="text-sm text-slate-500">Category</dt><dd>{{ $ticket->category->name }}</dd></div><div><dt class="text-sm text-slate-500">Status</dt><dd>{{ $ticket->status->name }}</dd></div><div><dt class="text-sm text-slate-500">Department selected</dt><dd>{{ $ticket->customer_selected_department_name }}</dd></div><div><dt class="text-sm text-slate-500">Submitted</dt><dd>{{ $ticket->submitted_at->toDateString() }}</dd></div></dl>
        @if($ticket->previousTicket)<p class="rounded bg-slate-50 p-3 text-sm">This ticket is a follow-up to reference <span class="font-mono">{{ $ticket->previousTicket->public_reference }}</span>. Access to that ticket is managed separately.</p>@endif
        <div><h2 class="font-semibold">Description</h2><p class="mt-1 whitespace-pre-wrap">{{ $ticket->customer_description }}</p></div>
        <div><h2 class="font-semibold">Your contact information</h2><p class="mt-1">{{ $ticket->customer_name }}</p>@if($ticket->customer_email)<p>{{ $ticket->customer_email }}</p>@endif @if($ticket->customer_phone)<p>{{ $ticket->customer_phone }}</p>@endif</div>
    </section>
    <a class="inline-flex rounded-lg bg-blue-700 px-4 py-2 font-semibold text-white" href="{{ route('customer-tickets.follow-ups.create',$ticket->public_reference) }}">Submit a follow-up</a>
</main></body></html>
