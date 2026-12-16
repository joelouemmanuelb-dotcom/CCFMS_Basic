<x-ui.card class="min-w-0 overflow-hidden" aria-labelledby="recent-system-history-heading">
    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 sm:px-6">
        <div><h3 id="recent-system-history-heading" class="font-semibold text-slate-950">Recent operational activity</h3><p class="mt-1 text-sm text-slate-500">Events authorized for your account</p></div>
        <a href="{{ route('system-history.index') }}" class="shrink-0 text-sm font-semibold text-indigo-700 hover:text-indigo-900">View history</a>
    </div>
    @forelse($recentActivity as $activity)
        <article class="border-b border-slate-100 px-5 py-4 last:border-b-0 sm:px-6">
            <div class="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between"><a href="{{ route('system-history.show', $activity->id) }}" class="font-medium text-slate-900 hover:text-indigo-800">{{ app(\App\Services\SystemHistoryPresenter::class)->summary($activity) }}</a><time class="shrink-0 text-xs text-slate-500" datetime="{{ $activity->occurred_at->toIso8601String() }}">{{ $activity->occurred_at->timezone('Asia/Manila')->format('M j, Y · g:i A') }}</time></div>
            <p class="mt-1 break-words text-sm text-slate-600">
                {{ $activity->actor_snapshot['name'] ?? $activity->actor_snapshot['label'] ?? 'System' }}
                @if($activity->subject_snapshot)
                    <span aria-hidden="true"> · </span>{{ $activity->subject_snapshot['name'] ?? '' }}
                @endif
                @if($activity->department_snapshot)
                    <span aria-hidden="true"> · </span>{{ $activity->department_snapshot['name'] ?? '' }}
                @endif
            </p>
        </article>
    @empty
        <x-ui.empty-state title="No operational activity yet" description="Authorized operational events will appear here when they are recorded." />
    @endforelse
</x-ui.card>
