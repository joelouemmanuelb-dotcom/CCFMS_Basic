@extends('layouts.super-admin')

@section('title', 'Profile and Security')

@section('content')
<div class="mx-auto max-w-5xl space-y-7">
    <header>
        <a href="{{ route('dashboard') }}" class="text-sm font-medium text-blue-700 hover:text-blue-900">← Dashboard</a>
        <p class="mt-4 text-sm font-semibold text-blue-700">Account settings</p>
        <h2 class="mt-1 text-3xl font-bold tracking-tight text-slate-950">Profile and security</h2>
        <p class="mt-2 text-sm text-slate-600">Review your staff identity and keep your sign-in details current.</p>
        <a href="{{ route('profile.history') }}" class="mt-3 inline-flex rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">View private account history</a>
    </header>

    <x-ui.card aria-labelledby="identity-heading" class="overflow-hidden">
        <div class="border-b border-slate-100 px-5 py-4 sm:px-6"><h3 id="identity-heading" class="font-semibold text-slate-950">Staff identity</h3><p class="mt-1 text-sm text-slate-500">Employee ID, role, and account status are managed through governance.</p></div>
        <dl class="grid gap-4 p-5 sm:grid-cols-3 sm:p-6">
            <div class="rounded-xl bg-slate-50 p-4"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Employee ID</dt><dd class="mt-2 break-all font-medium text-slate-900">{{ $user->employee_id }}</dd></div>
            <div class="rounded-xl bg-slate-50 p-4"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Role</dt><dd class="mt-2 font-medium text-slate-900">{{ str($user->role->value)->replace('_', ' ')->title() }}</dd></div>
            <div class="rounded-xl bg-slate-50 p-4"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Account status</dt><dd class="mt-2"><span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $user->is_active ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800' }}">{{ $user->is_active ? 'Active' : 'Inactive' }}</span></dd></div>
        </dl>
        <form method="post" action="{{ route('profile.update') }}" class="space-y-5 border-t border-slate-100 p-5 sm:p-6">@csrf @method('PATCH')
            <div><h4 class="font-semibold text-slate-900">Personal information</h4><p class="mt-1 text-sm text-slate-500">Changes are recorded in your private account history.</p></div>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block text-sm font-medium text-slate-700">Full name<input name="name" value="{{ old('name', $user->name) }}" required maxlength="255" autocomplete="name" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"></label>
                <label class="block text-sm font-medium text-slate-700">Username<input name="username" value="{{ old('username', $user->username) }}" required maxlength="255" autocomplete="username" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"></label>
                <label class="block text-sm font-medium text-slate-700 sm:col-span-2">Email<input name="email" type="email" value="{{ old('email', $user->email) }}" required maxlength="255" autocomplete="email" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"></label>
            </div>
            <div class="flex justify-end"><button class="rounded-lg bg-blue-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-400 focus:ring-offset-2">Save profile</button></div>
        </form>
    </x-ui.card>

    <x-ui.card aria-labelledby="password-heading" class="overflow-hidden">
        <div class="border-b border-slate-100 px-5 py-4 sm:px-6"><h3 id="password-heading" class="font-semibold text-slate-950">Change password</h3><p class="mt-1 text-sm text-slate-500">Confirm your current password before setting a new one.</p></div>
        <form method="post" action="{{ route('profile.password.update') }}" class="space-y-5 p-5 sm:p-6">@csrf @method('PATCH')
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block text-sm font-medium text-slate-700 sm:col-span-2">Current password<input name="current_password" type="password" required autocomplete="current-password" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"></label>
                <label class="block text-sm font-medium text-slate-700">New password<input name="password" type="password" minlength="12" required autocomplete="new-password" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"><span class="mt-1 block text-xs font-normal text-slate-500">Use at least 12 characters.</span></label>
                <label class="block text-sm font-medium text-slate-700">Confirm new password<input name="password_confirmation" type="password" minlength="12" required autocomplete="new-password" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"></label>
            </div>
            <div class="flex flex-col gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:items-center sm:justify-between"><p class="text-xs leading-5 text-slate-500">Passwords are never included in governance audit details. Other sessions are cleared when database sessions are enabled.</p><button class="shrink-0 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-blue-400 focus:ring-offset-2">Update password</button></div>
        </form>
    </x-ui.card>
</div>
@endsection
