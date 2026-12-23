@extends('layouts.super-admin')
@section('content')
<main class="mx-auto max-w-5xl p-6">
    <h1 class="text-2xl font-semibold">CR permissions for {{ $ticket->public_reference }}</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    <form method="post" action="{{ route('tickets.cr-grants.store', $ticket) }}" class="my-6 space-y-3">
        @csrf
        <label>Eligible CR recipient <select name="recipient_user_id" required>@foreach ($eligibleCr as $user)<option value="{{ $user->id }}">{{ $user->name }} ({{ $user->email }})</option>@endforeach</select></label>
        <fieldset><legend>Independent permissions</legend>@foreach (\App\Enums\TicketCrPermission::cases() as $permission)<label class="mr-3"><input type="checkbox" name="permissions[]" value="{{ $permission->value }}"> {{ str($permission->value)->replace('_', ' ')->title() }}</label>@endforeach</fieldset>
        <label>Expiry (optional) <input type="datetime-local" name="expires_at"></label>
        <label>Reason (optional) <input name="reason" maxlength="500"></label>
        <button type="submit">Issue permissions</button>
    </form>
    <h2 class="text-xl font-semibold">Permission history</h2>
    @foreach ($grants as $grant)
        <article class="my-3 rounded border p-3">
            <p>{{ $grant->recipient->name }} — {{ $grant->permission->value }} — issued {{ $grant->issued_at }} by {{ $grant->issuer->name }} — expires {{ $grant->expires_at ?? 'never' }} — {{ $grant->revoked_at ? 'inactive' : 'not revoked' }}</p>
            @if ($grant->revoked_at)<p>Revoked {{ $grant->revoked_at }}{{ $grant->revoker ? ' by '.$grant->revoker->name : ' due to expiry' }}</p>@endif
            @if (!$grant->revoked_at && (!$grant->expires_at || $grant->expires_at->isFuture()))
                <form method="post" action="{{ route('tickets.cr-grants.revoke', [$ticket, $grant]) }}">@csrf @method('delete')<input name="reason" maxlength="500" placeholder="Optional reason"><button>Revoke this permission</button></form>
                <form method="post" action="{{ route('tickets.cr-grants.revoke-all', [$ticket, $grant->recipient]) }}">@csrf @method('delete')<input name="reason" maxlength="500" placeholder="Optional reason"><button>Revoke all permissions for {{ $grant->recipient->name }}</button></form>
                @if ($grant->expires_at)<form method="post" action="{{ route('tickets.cr-grants.extend', [$ticket, $grant]) }}">@csrf @method('patch')<input type="datetime-local" name="expires_at" required><button>Extend expiry</button></form>@endif
            @endif
        </article>
    @endforeach
</main>
@endsection
