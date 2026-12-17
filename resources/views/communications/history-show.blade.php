@extends('layouts.super-admin')
@section('title','Historical '.$message->category)
@section('content')
<main class="mx-auto max-w-4xl space-y-5">
    <a class="text-sm text-blue-700" href="{{ route('communications.history') }}">← Communication History</a>
    <article class="rounded-xl border bg-white p-5 sm:p-8 dark:border-slate-700 dark:bg-slate-900">
        <p class="text-xs font-bold uppercase tracking-wide">{{ $message->category==='memo'?'Formal memo':$message->category }}@if($message->category==='warning') · {{ ucfirst($message->severity) }} severity @endif</p>
        <h1 class="mt-2 text-2xl font-bold">{{ $message->subject }}</h1>
        <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2"><div><dt class="text-slate-500">Sender</dt><dd>{{ $message->sender_snapshot['name']??'Former staff' }}</dd></div><div><dt class="text-slate-500">Audience</dt><dd>{{ ucfirst($message->audience_type) }}</dd></div><div><dt class="text-slate-500">Published</dt><dd>{{ $message->published_at->timezone('Asia/Manila')->format('M j, Y g:i A') }} Asia/Manila</dd></div><div><dt class="text-slate-500">Archived</dt><dd>{{ ($archiveEvent?->occurred_at??$message->active_until)->timezone('Asia/Manila')->format('M j, Y g:i A') }} Asia/Manila</dd></div><div><dt class="text-slate-500">Status</dt><dd>Historical · content retained</dd></div></dl>
        @if($canSeeRecipientStatus)<div class="mt-4"><h2 class="font-semibold">Original audience</h2><ul class="mt-1 list-inside list-disc text-sm">@foreach(($message->audience_snapshot ?? []) as $person)<li>{{ $person['name']??'Former staff' }} · {{ $person['role']??'Unknown role' }}</li>@endforeach</ul></div>@endif
        <div class="prose mt-6 max-w-none whitespace-pre-wrap dark:prose-invert">{{ $message->body }}</div>
    </article>
    <section class="rounded-xl border bg-white p-5 dark:border-slate-700 dark:bg-slate-900">
        <h2 class="font-semibold">{{ $canSeeRecipientStatus?'Recipient delivery and status':'Your recipient record' }}</h2>
        <div class="mt-3 space-y-2">
            @foreach($recipients as $row)
                <article class="rounded border p-3 text-sm dark:border-slate-700"><p class="font-medium">{{ $canSeeRecipientStatus?($row->recipient_snapshot['name']??'Former staff'):'Your record' }}</p><p class="mt-1 text-slate-600 dark:text-slate-300">Delivered · Read {{ $row->read_at?$row->read_at->timezone('Asia/Manila')->format('M j, Y g:i A'):'No' }} ·
                    @if($message->requires_acknowledgment)
                        Acknowledged {{ $row->acknowledged_at?$row->acknowledged_at->timezone('Asia/Manila')->format('M j, Y g:i A'):'No' }}
                    @else
                        Acknowledgment not required
                    @endif
                </p></article>
            @endforeach
        </div>
    </section>
</main>
@endsection
