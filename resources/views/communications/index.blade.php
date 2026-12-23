@extends('layouts.super-admin')

@php
    $sectionTitle = match ($section) {
        'announcements' => 'Announcements and Memos',
        'warnings' => 'Warnings',
        'notifications' => 'System Notifications',
        'sent' => 'Sent Communications',
        default => 'Overview / Inbox',
    };
@endphp

@section('title', $sectionTitle)

@section('content')
<main class="mx-auto max-w-6xl space-y-8">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-sm font-semibold text-blue-700 dark:text-blue-300">Communications workspace</p>
            <h1 class="mt-1 text-2xl font-bold">{{ $sectionTitle }}</h1>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">Staff communications and notifications available to you.</p>
        </div>
        @can('send-any-communication')
            @if(in_array($section, ['overview', 'announcements', 'warnings'], true))
                <a href="{{ route('communications.create') }}" class="rounded-lg bg-blue-700 px-4 py-2 font-semibold text-white">Create communication</a>
            @endif
        @endcan
    </header>

    @foreach([['announcement','Announcements','text-blue-700'],['memo','Memos','text-amber-700'],['warning','Warnings','text-rose-700']] as [$category,$label,$color])
        @if($section === 'overview' || ($section === 'announcements' && $category !== 'warning') || ($section === 'warnings' && $category === 'warning'))
            <section>
                @if($section === 'overview')<h2 class="mb-3 text-lg font-semibold {{ $color }}">{{ $label }}</h2>@endif
                <div class="grid gap-3 md:grid-cols-2">
                    @forelse($active->where('message.category',$category) as $recipient)
                        <a href="{{ route('communications.show',$recipient->message) }}" class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                            <div class="flex justify-between gap-2">
                                <span class="text-xs font-bold uppercase">{{ $category==='memo'?'Formal memo':($category==='warning'?ucfirst($recipient->message->severity).' warning':'Announcement') }}</span>
                                @if(!$recipient->read_at)<span class="rounded-full bg-blue-700 px-2 py-1 text-xs text-white">New</span>@endif
                            </div>
                            <h2 class="mt-1 font-semibold">{{ $recipient->message->subject }}</h2>
                            <p class="mt-2 line-clamp-2 text-sm text-slate-600 dark:text-slate-300">{{ $recipient->message->body }}</p>
                            <p class="mt-3 text-xs text-slate-500">{{ $recipient->message->sender_snapshot['name']??'Former staff' }} · {{ $recipient->message->published_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}</p>
                        </a>
                    @empty
                        @if($section !== 'overview')<p class="rounded-xl border border-dashed p-5 text-sm text-slate-500">No active {{ strtolower($label) }}.</p>@endif
                    @endforelse
                </div>
            </section>
        @endif
    @endforeach
    @if(in_array($section, ['overview', 'announcements', 'warnings'], true)){{ $active->links() }}@endif

    @if(in_array($section, ['overview', 'notifications'], true))
        <section id="system-notifications">
            @if($section === 'overview')<h2 class="mb-3 text-lg font-semibold">System Notifications</h2>@endif
            <div class="space-y-2">
                @forelse($activeNotifications as $notification)
                    <a href="{{ route('communications.notification',$notification->id) }}" class="block rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-700 dark:bg-slate-900">
                        <div class="flex justify-between">
                            <span class="font-medium">{{ $notification->data['subject']??'System update' }}</span>
                            <span class="text-xs text-slate-500">{{ ($notification->data['lifecycle']??'')==='operational'?'Operational':'Internal' }} · {{ $notification->created_at->timezone('Asia/Manila')->format('M j, g:i A') }}</span>
                        </div>
                        @if(!$notification->read_at)<span class="text-xs font-semibold text-blue-700">Unread</span>@endif
                    </a>
                @empty
                    <p class="text-sm text-slate-500">No active notifications.</p>
                @endforelse
            </div>
            <a class="mt-3 inline-block text-sm font-semibold text-blue-700" href="{{ route('communications.history',['category'=>'internal_notification']) }}">View expired internal notifications</a>
        </section>
    @endif

    @if(in_array($section, ['overview', 'sent'], true))
        <section>
            @if($section === 'overview')<h2 class="mb-3 text-lg font-semibold">Sent by you</h2>@endif
            <div class="space-y-2">
                @forelse($sent as $message)
                    <a href="{{ route('communications.sent',$message) }}" class="flex justify-between rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-700 dark:bg-slate-900">
                        <span>{{ $message->category==='memo'?'Memo':($message->category==='warning'?'Warning':'Announcement') }}: {{ $message->subject }}</span>
                        <span class="text-sm text-slate-500">{{ $message->acknowledged_count }}/{{ $message->recipients_count }} acknowledged</span>
                    </a>
                @empty
                    <p class="text-sm text-slate-500">No sent communications.</p>
                @endforelse
            </div>
            {{ $sent->links() }}
        </section>
    @endif
</main>
@endsection
