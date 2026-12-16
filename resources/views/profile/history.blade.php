@extends('layouts.super-admin')

@section('title', 'Private Account History')

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    <header>
        <a href="{{ $account->is(auth()->user()) ? route('profile.show') : route('staff.index') }}" class="text-sm font-semibold text-blue-700 hover:text-blue-900">Back</a>
        <p class="mt-4 text-sm font-semibold text-blue-700">Private account history</p>
        <h2 class="mt-1 text-3xl font-bold tracking-tight text-slate-950">{{ $account->is(auth()->user()) ? 'Your account changes' : 'Account changes for '.$account->name }}</h2>
        <p class="mt-2 text-sm text-slate-600">Only the account owner and Super Admins can view these self-service changes.</p>
    </header>

    <x-ui.card class="divide-y divide-slate-100">
        @forelse($events as $event)
            <article class="space-y-2 p-5">
                <h3 class="font-semibold text-slate-900">{{ $event->action === 'staff.password_changed' ? 'Password changed' : 'Profile information updated' }}</h3>
                <p class="text-xs text-slate-500">{{ $event->created_at?->timezone('Asia/Manila')->format('M j, Y · g:i A') ?? 'Time unavailable' }}</p>
                @if($event->before_values || $event->after_values)
                    <p class="break-words text-sm text-slate-600">Before: {{ json_encode($event->before_values) }} · After: {{ json_encode($event->after_values) }}</p>
                @endif
            </article>
        @empty
            <x-ui.empty-state title="No private account changes" description="Your self-service profile and password changes will appear here." />
        @endforelse
        <div class="p-4">{{ $events->links() }}</div>
    </x-ui.card>
</div>
@endsection
