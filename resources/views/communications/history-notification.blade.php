@extends('layouts.super-admin')
@section('title','Historical internal notification')
@section('content')
<main class="mx-auto max-w-3xl space-y-5"><a class="text-sm text-blue-700" href="{{ route('communications.history') }}">← Communication History</a><article class="rounded-xl border bg-white p-5 sm:p-8 dark:border-slate-700 dark:bg-slate-900"><p class="text-xs font-semibold uppercase tracking-wide">Expired internal notification · Historical</p><h1 class="mt-2 text-2xl font-bold">{{ $item->data['subject']??'Internal notice' }}</h1><p class="mt-2 text-sm text-slate-500">Created {{ $item->created_at->timezone('Asia/Manila')->format('M j, Y g:i A') }} · Expired {{ \Illuminate\Support\Carbon::parse($item->data['active_until'])->timezone('Asia/Manila')->format('M j, Y g:i A') }} Asia/Manila</p><div class="prose mt-6 max-w-none whitespace-pre-wrap dark:prose-invert">{{ $item->data['body']??'' }}</div></article></main>
@endsection
