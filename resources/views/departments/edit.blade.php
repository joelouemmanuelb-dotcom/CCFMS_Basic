@extends('layouts.super-admin')

@section('title', 'Edit Department')

@section('content')
<div class="mx-auto max-w-3xl space-y-7">
    <header>
        <a href="{{ route('departments.index') }}" class="text-sm font-semibold text-blue-700 hover:text-blue-900">Back to departments</a>
        <p class="mt-4 text-sm font-semibold text-blue-700">Organization</p>
        <h2 class="mt-1 text-3xl font-bold tracking-tight text-slate-950">Edit department</h2>
        <p class="mt-2 text-sm text-slate-600">Update the department name or code. Staff assignments remain unchanged.</p>
    </header>

    <x-ui.card class="overflow-hidden">
        <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
            <h3 class="font-semibold text-slate-950">{{ $department->name }}</h3>
            <p class="mt-1 text-sm text-slate-500">Created {{ $department->created_at?->timezone('Asia/Manila')->format('M j, Y · g:i A') ?? 'date unavailable' }}</p>
        </div>
        <form method="post" action="{{ route('departments.update', $department) }}" class="space-y-5 p-5 sm:p-6">
            @csrf @method('PUT')
            <label class="block text-sm font-medium text-slate-700">Department name
                <input name="name" value="{{ old('name', $department->name) }}" required maxlength="255" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
            </label>
            <label class="block text-sm font-medium text-slate-700">Department code
                <input name="code" value="{{ old('code', $department->code) }}" required maxlength="50" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm uppercase shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
            </label>
            <div class="flex flex-col-reverse justify-between gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:items-center">
                <p class="text-sm text-slate-500">Current status: <x-ui.badge :variant="$department->is_active ? 'success' : 'neutral'">{{ $department->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></p>
                <div class="flex justify-end gap-2"><a href="{{ route('departments.index') }}" class="inline-flex min-h-10 items-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Cancel</a><x-ui.button>Save changes</x-ui.button></div>
            </div>
        </form>
    </x-ui.card>
</div>
@endsection
