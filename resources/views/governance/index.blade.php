@extends('layouts.super-admin')

@section('title', 'Governance Requests')

@section('content')
<div class="mx-auto max-w-7xl space-y-7">
    <header>
        <p class="text-sm font-semibold text-blue-700">Administration</p>
        <h2 class="mt-1 text-3xl font-bold tracking-tight text-slate-950">Governance requests</h2>
        <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">Review promotion requests and recommendations, and follow their decisions and governance history.</p>
    </header>

    @if ($candidates->isNotEmpty())
        <x-ui.card class="overflow-hidden" aria-labelledby="new-request-heading">
            <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
                <h3 id="new-request-heading" class="font-semibold text-slate-950">Submit a governance request</h3>
                <p class="mt-1 text-sm text-slate-500">A Super Admin must approve the request before a role changes.</p>
            </div>
            <form method="post" action="{{ route('governance-requests.store') }}" class="grid gap-4 p-5 sm:grid-cols-2 sm:p-6">
                @csrf
                <label class="block text-sm font-medium text-slate-700">Staff member
                    <select name="target_user_id" required class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                        <option value="">Choose a staff member</option>
                        @foreach ($candidates as $candidate)
                            <option value="{{ $candidate->id }}" @selected(old('target_user_id') == $candidate->id)>{{ $candidate->name }} · {{ str($candidate->role->value)->replace('_', ' ')->title() }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm font-medium text-slate-700">Request type
                    <select name="type" required class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                        <option value="admin_promotion" @selected(old('type') === 'admin_promotion')>Request Admin promotion</option>
                        <option value="super_admin_recommendation" @selected(old('type') === 'super_admin_recommendation')>Recommend for Super Admin</option>
                    </select>
                </label>
                <label class="block text-sm font-medium text-slate-700 sm:col-span-2">Reason
                    <textarea name="reason" required minlength="10" maxlength="5000" rows="3" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm" placeholder="Explain the request and supporting reasons">{{ old('reason') }}</textarea>
                </label>
                <div class="sm:col-span-2 sm:flex sm:justify-end"><x-ui.button>Submit request</x-ui.button></div>
            </form>
        </x-ui.card>
    @endif

    <x-ui.card class="overflow-hidden" aria-labelledby="pending-requests-heading">
        <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
            <h3 id="pending-requests-heading" class="font-semibold text-slate-950">Pending requests</h3>
            <p class="mt-1 text-sm text-slate-500">{{ number_format($pending->total()) }} awaiting review.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[820px] border-collapse text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3 font-semibold">Request</th><th class="px-5 py-3 font-semibold">Requester</th><th class="px-5 py-3 font-semibold">Target</th><th class="px-5 py-3 font-semibold">Status</th><th class="px-5 py-3 font-semibold">Submitted</th><th class="px-5 py-3 font-semibold">Actions</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($pending as $item)
                        <tr>
                            <td class="px-5 py-4"><p class="font-semibold text-slate-900">{{ str($item->type)->replace('_', ' ')->headline() }}</p><p class="mt-1 max-w-sm whitespace-normal text-xs leading-5 text-slate-500">{{ $item->reason }}</p></td>
                            <td class="px-5 py-4 text-slate-700">{{ $item->requester?->name ?? 'Restricted account' }}</td>
                            <td class="px-5 py-4 text-slate-700">{{ $item->target?->name ?? 'Restricted account' }}</td>
                            <td class="px-5 py-4"><x-ui.badge variant="warning">Pending</x-ui.badge></td>
                            <td class="px-5 py-4 whitespace-nowrap text-slate-600">{{ $item->created_at?->timezone('Asia/Manila')->format('M j, Y · g:i A') ?? 'Unavailable' }}</td>
                            <td class="px-5 py-4">
                                @can('review-promotion-requests', $item)
                                    <form method="post" action="{{ route('governance-requests.review', $item) }}" class="flex min-w-64 flex-col gap-2">
                                        @csrf @method('PATCH')
                                        <select name="decision" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"><option value="approved">Approve</option><option value="rejected">Reject</option></select>
                                        <input name="explanation" required minlength="3" maxlength="5000" placeholder="Decision explanation" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                        <button class="rounded-lg bg-blue-700 px-3 py-2 text-sm font-semibold text-white hover:bg-blue-800">Record decision</button>
                                    </form>
                                @else
                                    <span class="text-sm text-slate-500">Awaiting Super Admin review</span>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-ui.empty-state title="No pending requests" description="New requests will appear here for review." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-5 py-3">{{ $pending->links() }}</div>
    </x-ui.card>

    <x-ui.card class="overflow-hidden" aria-labelledby="reviewed-requests-heading">
        <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
            <h3 id="reviewed-requests-heading" class="font-semibold text-slate-950">Reviewed requests</h3>
            <p class="mt-1 text-sm text-slate-500">Completed decisions remain available for governance history.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] border-collapse text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3 font-semibold">Request</th><th class="px-5 py-3 font-semibold">Requester</th><th class="px-5 py-3 font-semibold">Target</th><th class="px-5 py-3 font-semibold">Status</th><th class="px-5 py-3 font-semibold">Submitted</th><th class="px-5 py-3 font-semibold">Reviewed by</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($history as $item)
                        <tr>
                            <td class="px-5 py-4"><p class="font-semibold text-slate-900">{{ str($item->type)->replace('_', ' ')->headline() }}</p><p class="mt-1 max-w-sm whitespace-normal text-xs leading-5 text-slate-500">{{ $item->review_explanation }}</p></td>
                            <td class="px-5 py-4 text-slate-700">{{ $item->requester?->name ?? 'Restricted account' }}</td>
                            <td class="px-5 py-4 text-slate-700">{{ $item->target?->name ?? 'Restricted account' }}</td>
                            <td class="px-5 py-4"><x-ui.badge :variant="$item->status === 'approved' ? 'success' : 'danger'">{{ ucfirst($item->status) }}</x-ui.badge></td>
                            <td class="px-5 py-4 whitespace-nowrap text-slate-600">{{ $item->created_at?->timezone('Asia/Manila')->format('M j, Y · g:i A') ?? 'Unavailable' }}</td>
                            <td class="px-5 py-4 text-slate-700">{{ $item->reviewer?->name ?? 'Restricted account' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-ui.empty-state title="No reviewed requests" description="Approved and rejected requests will remain listed here." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-5 py-3">{{ $history->links() }}</div>
    </x-ui.card>

    <x-ui.card class="overflow-hidden" aria-labelledby="governance-audit-heading">
        <div class="border-b border-slate-100 px-5 py-4 sm:px-6"><h3 id="governance-audit-heading" class="font-semibold text-slate-950">Governance audit history</h3><p class="mt-1 text-sm text-slate-500">Account changes and decisions with sensitive account details redacted according to your access.</p></div>
        <div class="divide-y divide-slate-100">
            @forelse ($audits as $audit)
                <article class="break-words px-5 py-4 sm:px-6">
                    <p class="text-sm font-semibold text-slate-800">{{ str($audit->action)->replace('.', ' ')->headline() }}</p>
                    <p class="mt-1 text-xs text-slate-500">{{ $audit->created_at?->timezone('Asia/Manila')->format('M j, Y · g:i A') }} · {{ $audit->actor?->name ?? $audit->actor_label ?? 'Restricted account' }} → {{ $audit->target?->name ?? 'Restricted account' }}</p>
                    @if ($audit->reason)<p class="mt-2 text-sm text-slate-600">{{ $audit->reason }}</p>@endif
                    @if ($audit->before_values || $audit->after_values)<p class="mt-2 text-xs text-slate-500">Before: {{ json_encode($audit->before_values) }} · After: {{ json_encode($audit->after_values) }}</p>@endif
                </article>
            @empty
                <x-ui.empty-state title="No audit activity yet" description="Governance changes will be recorded here." />
            @endforelse
        </div>
        <div class="border-t border-slate-100 px-5 py-3">{{ $audits->links() }}</div>
    </x-ui.card>
</div>
@endsection
