@extends('layouts.super-admin')
@section('title','Communication History')
@section('content')
<main class="mx-auto max-w-6xl space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div><a class="text-sm text-blue-700" href="{{ route('communications.index') }}">Communications</a><h1 class="mt-2 text-2xl font-bold">Communication History</h1><p class="mt-1 text-sm text-slate-600 dark:text-slate-300">Expired announcements, memos, warnings, and internal notifications.</p></div>
        @if($isSuperAdmin)<a class="rounded-lg border px-4 py-2 text-sm" href="{{ route('private-chat-oversight.index') }}">Private chat oversight</a>@else<a class="rounded-lg border px-4 py-2 text-sm" href="{{ route('private-chat.index') }}">Persistent private chats</a>@endif
    </header>
    <form method="GET" action="{{ route('communications.history') }}" class="grid gap-3 rounded-xl border bg-white p-4 dark:border-slate-700 dark:bg-slate-900 sm:grid-cols-2 lg:grid-cols-5">
        <label class="text-sm">Search<input class="mt-1 w-full rounded border p-2 dark:bg-slate-800" name="search" value="{{ $filters['search']??'' }}" maxlength="100" placeholder="Subject or content"></label>
        <label class="text-sm">Category<select class="mt-1 w-full rounded border p-2 dark:bg-slate-800" name="category"><option value="all">All categories</option>@foreach(['announcement'=>'Announcements','memo'=>'Memos','warning'=>'Warnings','internal_notification'=>'Internal notifications'] as $value=>$label)<option value="{{ $value }}" @selected(($filters['category']??'all')===$value)>{{ $label }}</option>@endforeach</select></label>
        <label class="text-sm">From<input class="mt-1 w-full rounded border p-2 dark:bg-slate-800" type="date" name="from" value="{{ $filters['from']??'' }}"></label>
        <label class="text-sm">To<input class="mt-1 w-full rounded border p-2 dark:bg-slate-800" type="date" name="to" value="{{ $filters['to']??'' }}"></label>
        <div class="flex items-end gap-2"><button class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white">Search</button><a class="rounded-lg border px-4 py-2 text-sm" href="{{ route('communications.history') }}">Clear</a></div>
    </form>
    <section aria-labelledby="archived-communications-heading">
        <h2 id="archived-communications-heading" class="text-lg font-semibold">Archived communications</h2>
        <div class="mt-3 space-y-3">
            @forelse($messages as $message)
                <a href="{{ route('communications.history.show',$message) }}" class="block rounded-xl border bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                    <div class="flex flex-wrap items-center justify-between gap-2"><span class="text-xs font-bold uppercase tracking-wide {{ $message->category==='warning'?'text-rose-700':($message->category==='memo'?'text-amber-700':'text-blue-700') }}">{{ $message->category==='memo'?'Formal memo':$message->category }}@if($message->category==='warning') · {{ ucfirst($message->severity) }} severity @endif</span><span class="text-xs text-slate-500">Historical · expired {{ $message->history_archived_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}</span></div>
                    <h3 class="mt-1 font-semibold">{{ $message->subject }}</h3><p class="mt-1 line-clamp-2 text-sm text-slate-600 dark:text-slate-300">{{ $message->body }}</p>
                    <p class="mt-2 text-xs text-slate-500">From {{ $message->sender_snapshot['name']??'Former staff' }} · {{ $message->published_at->timezone('Asia/Manila')->format('M j, Y g:i A') }} · {{ ucfirst($message->audience_type) }} audience</p>
                </a>
            @empty<p class="rounded-xl border border-dashed p-5 text-sm text-slate-500">No archived communications match these filters.</p>@endforelse
        </div>{{ $messages->links() }}
    </section>
    @if(($filters['category']??'all')==='all'||($filters['category']??'')==='internal_notification')
    <section aria-labelledby="internal-notifications-heading">
        <h2 id="internal-notifications-heading" class="text-lg font-semibold">Expired internal notifications</h2>
        <div class="mt-3 space-y-2">@forelse($notifications as $notification)<a class="block rounded-xl border bg-white p-4 dark:border-slate-700 dark:bg-slate-900" href="{{ route('communications.history.notifications.show',$notification->id) }}"><div class="flex justify-between gap-2"><span class="font-medium">{{ $notification->data['subject']??'Internal notice' }}</span><span class="text-xs text-slate-500">Historical · expired {{ \Illuminate\Support\Carbon::parse($notification->data['active_until'])->timezone('Asia/Manila')->format('M j, Y g:i A') }}</span></div><p class="mt-1 text-sm text-slate-500">Created {{ $notification->created_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}</p></a>@empty<p class="rounded-xl border border-dashed p-5 text-sm text-slate-500">No expired internal notifications match these filters.</p>@endforelse</div>{{ $notifications->links() }}
    </section>
    @endif
    <section class="rounded-xl border border-slate-200 p-4 dark:border-slate-700"><h2 class="font-semibold">Persistent private chats</h2><p class="mt-1 text-sm text-slate-600 dark:text-slate-300">Private chats do not expire. Participant access follows the existing chat permissions. Archived or restricted conversations and oversight records remain available only through Super Admin oversight.</p><a class="mt-3 inline-block text-sm font-semibold text-blue-700" href="{{ $isSuperAdmin?route('private-chat-oversight.index'):route('private-chat.index') }}">{{ $isSuperAdmin?'Open restricted chat oversight':'Open your private chats' }}</a></section>
</main>
@endsection
