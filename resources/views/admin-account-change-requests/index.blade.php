@extends('layouts.super-admin')

@section('title', $isReviewer ? 'Admin Change Review' : 'My Admin Change Requests')

@section('content')
<div class="mx-auto max-w-7xl space-y-7">
    <header>
        <p class="text-sm font-semibold text-blue-700">Admin account governance</p>
        <h2 class="mt-1 text-3xl font-bold tracking-tight text-slate-950">{{ $isReviewer ? 'Admin change review' : 'My Admin change requests' }}</h2>
        <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">{{ $isReviewer ? 'Review identity and department requests. Approval applies only the stored values after a final eligibility and stale-state check.' : 'Track requests you submitted and read the Super Admin decision. Pending requests do not change the account.' }}</p>
    </header>

    @foreach ([['Pending requests', $pending, true], ['Reviewed request history', $history, false]] as [$sectionTitle, $requests, $isPending])
        <section class="space-y-4" aria-label="{{ $sectionTitle }}">
            <div class="flex items-center justify-between">
                <h3 class="text-lg font-semibold text-slate-950">{{ $sectionTitle }}</h3>
                <span class="rounded-full border border-slate-200 bg-white px-3 py-1 text-sm text-slate-600">{{ number_format($requests->total()) }}</span>
            </div>
            @forelse ($requests as $item)
                @php
                    $currentValues = $isPending && $isReviewer && $item->target
                        ? ['employee_id' => $item->target->employee_id, 'name' => $item->target->name, 'username' => $item->target->username, 'email' => $item->target->email, 'department_id' => $item->target->department_id]
                        : $item->before_values;
                @endphp
                <x-ui.card class="overflow-hidden">
                    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-5 py-4 sm:px-6">
                        <div>
                            <h4 class="font-semibold text-slate-950">{{ $item->target?->name ?? 'Unavailable account' }}</h4>
                            <p class="mt-1 text-sm text-slate-600">Requested by {{ $item->requester?->name ?? 'Unavailable requester' }} · {{ $item->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') ?? 'Time unavailable' }}</p>
                        </div>
                        <x-ui.badge :variant="$item->status === 'approved' ? 'success' : ($item->status === 'pending' ? 'warning' : 'danger')">{{ ucfirst($item->status) }}</x-ui.badge>
                    </div>
                    <div class="grid gap-5 p-5 sm:grid-cols-2 sm:p-6">
                        <div>
                            <h5 class="text-xs font-bold uppercase tracking-wide text-slate-500">{{ $isPending && $isReviewer ? 'Current account values' : 'Before request' }}</h5>
                            <dl class="mt-3 space-y-2 text-sm">
                                @foreach ($currentValues as $field => $value)
                                    <div class="grid grid-cols-[9rem_minmax(0,1fr)] gap-3"><dt class="text-slate-500">{{ str($field)->replace('_', ' ')->headline() }}</dt><dd class="break-words font-medium text-slate-800">@if($field === 'department_id'){{ $departments->get($value)?->name ?? ($value ? 'Unavailable department' : 'No department') }}@else{{ $value }}@endif</dd></div>
                                @endforeach
                            </dl>
                            @if ($isPending && $isReviewer && $currentValues !== $item->before_values)
                                <p class="mt-3 rounded-lg bg-amber-50 p-3 text-xs text-amber-900">The account has changed since submission. Approval will mark this request stale and will not overwrite those changes.</p>
                            @endif
                        </div>
                        <div>
                            <h5 class="text-xs font-bold uppercase tracking-wide text-slate-500">Requested values</h5>
                            <dl class="mt-3 space-y-2 text-sm">
                                @foreach ($item->requested_values as $field => $value)
                                    <div class="grid grid-cols-[9rem_minmax(0,1fr)] gap-3"><dt class="text-slate-500">{{ str($field)->replace('_', ' ')->headline() }}</dt><dd class="break-words font-medium text-slate-800">@if($field === 'department_id'){{ $departments->get($value)?->name ?? ($value ? 'Unavailable department' : 'No department') }}@else{{ $value }}@endif</dd></div>
                                @endforeach
                            </dl>
                        </div>
                    </div>
                    <div class="space-y-2 border-t border-slate-100 px-5 py-4 sm:px-6">
                        <p class="text-sm"><span class="font-semibold text-slate-700">Reason:</span> <span class="text-slate-600">{{ $item->reason }}</span></p>
                        @if ($item->reviewer)
                            <p class="text-sm"><span class="font-semibold text-slate-700">Reviewed by:</span> <span class="text-slate-600">{{ $item->reviewer->name }} · {{ $item->reviewed_at?->timezone('Asia/Manila')->format('M j, Y g:i A') ?? 'Time unavailable' }}</span></p>
                        @endif
                        @if ($item->review_explanation)
                            <p class="text-sm"><span class="font-semibold text-slate-700">Decision:</span> <span class="text-slate-600">{{ $item->review_explanation }}</span></p>
                        @endif
                    </div>
                    @if ($isReviewer && $isPending)
                        <form method="post" action="{{ route('admin-account-change-requests.review', $item) }}" class="flex flex-col gap-3 border-t border-slate-100 bg-slate-50/70 p-5 sm:flex-row sm:items-end sm:p-6">
                            @csrf @method('PATCH')
                            <label class="block text-sm font-medium text-slate-700 sm:w-40">Decision
                                <select name="decision" required class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"><option value="approved">Approve</option><option value="rejected">Reject</option></select>
                            </label>
                            <label class="block flex-1 text-sm font-medium text-slate-700">Explanation <span class="font-normal text-slate-500">(optional)</span>
                                <input name="explanation" maxlength="5000" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                            </label>
                            <x-ui.button>Record decision</x-ui.button>
                        </form>
                    @endif
                </x-ui.card>
            @empty
                <x-ui.card><x-ui.empty-state :title="$isPending ? 'No pending requests' : 'No reviewed requests'" :description="$isPending ? 'New Admin account change requests will appear here.' : 'Approved, rejected, and stale requests will appear here.'" /></x-ui.card>
            @endforelse
            <div>{{ $requests->links() }}</div>
        </section>
    @endforeach
</div>
@endsection
