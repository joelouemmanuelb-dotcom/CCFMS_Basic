@extends('layouts.super-admin')
@section('title', 'Ticket recorded')
@section('content')
<div class="mx-auto max-w-2xl space-y-5"><header><p class="text-sm font-semibold text-emerald-700">Ticket recorded</p><h2 class="mt-1 text-3xl font-bold">Customer submission saved</h2></header><x-ui.card class="space-y-4 p-6"><p>Ticket reference</p><p class="font-mono text-xl font-bold">{{ $ticket->public_reference }}</p><p class="text-sm text-slate-600">Encoder attribution has been recorded.</p>@if($canManageAccessLinks)<form method="post" action="{{ route('tickets.access-link.store', $ticket) }}">@csrf<button class="rounded-lg bg-blue-700 px-4 py-2 font-semibold text-white">Issue customer access link</button></form>@else<p class="text-sm text-slate-600">Customer access links can only be issued by authorized staff.</p>@endif<a href="{{ route('tickets.create') }}" class="block font-semibold text-blue-700">Encode another ticket</a></x-ui.card></div>
@endsection
