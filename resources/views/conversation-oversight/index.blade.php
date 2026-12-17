@extends('layouts.super-admin')
@section('title', 'Private Chat Oversight')
@section('content')
<main class="mx-auto w-full max-w-5xl overflow-y-auto p-4 sm:p-8">
    <h1 class="text-2xl font-bold">Private Chat Oversight</h1>
    <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">Restricted read-only administrative review. Each action requires your reason.</p>
    @if ($errors->any())<div role="alert" class="mt-4 rounded border border-red-300 bg-red-50 p-3 text-red-900 dark:bg-red-950 dark:text-red-100">{{ $errors->first() }}</div>@endif
    <form method="GET" class="mt-4 flex flex-col gap-2 sm:flex-row"><label class="sr-only" for="oversight-search">Search participants or conversation ID</label><input id="oversight-search" name="search" value="{{ $filters['search']??'' }}" placeholder="Search participant or ID" class="min-w-0 flex-1 rounded border p-2 dark:bg-slate-800"><label class="sr-only" for="oversight-status">Conversation status</label><select id="oversight-status" name="status" class="rounded border p-2 dark:bg-slate-800"><option value="all">All statuses</option>@foreach(['active','archived','restricted'] as $status)<option value="{{ $status }}" @selected(($filters['status']??'all')===$status)>{{ ucfirst($status) }}</option>@endforeach</select><button class="rounded border px-4 py-2">Filter</button></form>
    <div class="mt-6 space-y-3">
    @foreach ($conversations as $conversation)
        <article class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
            <p>Conversation #{{ $conversation->id }} · {{ $conversation->is_archived ? 'Archived' : ($conversation->is_restricted ? 'Restricted' : 'Active') }}</p>
            <p class="text-sm">{{ $conversation->participant_one_snapshot['name'] ?? 'Former staff' }} ({{ $conversation->participantOne?->is_active?'Active':'Inactive' }}) ↔ {{ $conversation->participant_two_snapshot['name'] ?? 'Former staff' }} ({{ $conversation->participantTwo?->is_active?'Active':'Inactive' }})</p>
            <form method="POST" action="{{ route('private-chat-oversight.show', $conversation) }}" class="mt-3 flex flex-col gap-2 sm:flex-row">@csrf
                <input name="reason" required minlength="10" maxlength="5000" value="{{ old('reason') }}" placeholder="Reason for review" class="min-w-0 flex-1 rounded border p-2 dark:bg-slate-800">
                <button class="rounded bg-blue-700 px-3 py-2 text-white">Review read-only</button>
            </form>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
            @foreach (['archive' => 'Archive', 'restrict' => 'Restrict'] as $action => $label)
                <form method="POST" action="{{ route('private-chat-oversight.'.$action, $conversation) }}" class="flex flex-col gap-2">@csrf @method('PATCH')
                    <label for="{{ $action }}-{{ $conversation->id }}" class="text-sm">Reason to {{ strtolower($label) }}</label>
                    <textarea id="{{ $action }}-{{ $conversation->id }}" name="reason" required minlength="10" maxlength="5000" class="rounded border p-2 dark:bg-slate-800">{{ old('reason') }}</textarea>
                    <button class="rounded border px-3 py-2 dark:border-slate-600">{{ $label }}</button>
                </form>
            @endforeach
            </div>
        </article>
    @endforeach
    </div>{{ $conversations->links() }}
</main>
@endsection
