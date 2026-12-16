<?php

namespace App\Http\Controllers;

use App\Enums\StaffRole;
use App\Models\StaffGovernanceAudit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class PrivateAccountHistoryController extends Controller
{
    public function own(Request $request): View
    {
        $account = $request->user();
        abort_unless($account->is_active, 403);

        return $this->historyView($account);
    }

    public function show(Request $request, int $userId): View
    {
        abort_unless($request->user()->is_active && $request->user()->role === StaffRole::SuperAdmin, 403);

        return $this->historyView(User::query()->findOrFail($userId));
    }

    private function historyView(User $account): View
    {
        $legacy = DB::table('staff_governance_audits')
            ->where('actor_id', $account->id)
            ->where('target_user_id', $account->id)
            ->whereIn('action', StaffGovernanceAudit::PRIVATE_SELF_ACTIONS)
            ->select(['id', 'action as event_type', 'before_values', 'after_values', 'created_at']);

        $historyQuery = $legacy;
        if (Schema::hasTable('private_account_change_history')) {
            $newHistory = DB::table('private_account_change_history')
                ->where('user_id', $account->id)
                ->select(['id', 'event_type', 'before_values', 'after_values', 'occurred_at as created_at']);
            $historyQuery = DB::query()->fromSub($legacy->unionAll($newHistory), 'private_account_history');
        }

        $events = $historyQuery->orderByDesc('created_at')->orderByDesc('id')->paginate(30);
        $events->getCollection()->transform(function (object $event): object {
            $event->action = $event->event_type;
            $event->before_values = is_array($event->before_values) ? $event->before_values : json_decode((string) $event->before_values, true);
            $event->after_values = is_array($event->after_values) ? $event->after_values : json_decode((string) $event->after_values, true);
            $event->created_at = CarbonImmutable::parse($event->created_at, 'UTC');

            return $event;
        });

        return view('profile.history', compact('account', 'events'));
    }
}
