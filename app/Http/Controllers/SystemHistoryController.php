<?php

namespace App\Http\Controllers;

use App\Enums\StaffRole;
use App\Models\Department;
use App\Models\SystemHistoryEvent;
use App\Services\SystemHistoryAccess;
use App\Services\SystemHistoryPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SystemHistoryController extends Controller
{
    public function index(Request $request, SystemHistoryAccess $access, SystemHistoryPresenter $presenter): View
    {
        $viewer = $request->user();
        $baseQuery = $access->queryFor($viewer);
        $available = Schema::hasTable('system_history_events');
        $domains = $available ? (clone $baseQuery)->distinct()->orderBy('event_domain')->pluck('event_domain')->all() : [];
        $eventTypes = $available ? (clone $baseQuery)->distinct()->orderBy('event_type')->pluck('event_type')->all() : [];
        $departmentIds = $this->authorizedDepartmentIds($viewer);
        $departmentOptions = $departmentIds === null
            ? Department::query()->orderBy('name')->get(['id', 'name', 'code'])
            : Department::query()->whereIn('id', $departmentIds)->orderBy('name')->get(['id', 'name', 'code']);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'domain' => ['nullable', 'string', Rule::in($domains)],
            'type' => ['nullable', 'string', Rule::in($eventTypes)],
            'department_id' => ['nullable', 'integer', Rule::in($departmentOptions->pluck('id')->all())],
            'actor_id' => ['nullable', 'integer', 'min:1'],
            'subject_id' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        if (! empty($filters['from']) && ! empty($filters['to']) && $filters['from'] > $filters['to']) {
            throw ValidationException::withMessages(['to' => 'The end date must be on or after the start date.']);
        }
        if ((isset($filters['actor_id']) || isset($filters['subject_id']))
            && ! in_array($viewer->role, [StaffRole::Admin, StaffRole::SuperAdmin], true)) {
            throw ValidationException::withMessages(['actor_id' => 'Actor and subject filters are not available for this role.']);
        }
        if (! $available) {
            $events = new LengthAwarePaginator([], 0, 25, LengthAwarePaginator::resolveCurrentPage(), [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
            ]);

            return view('system-history.index', compact('events', 'filters', 'domains', 'eventTypes', 'departmentOptions', 'available', 'presenter'));
        }

        $events = $baseQuery
            ->when($filters['domain'] ?? null, fn (Builder $query, string $domain) => $query->where('event_domain', $domain))
            ->when($filters['type'] ?? null, fn (Builder $query, string $type) => $query->where('event_type', $type))
            ->when($filters['department_id'] ?? null, fn (Builder $query, int $departmentId) => $query->where('department_id', $departmentId))
            ->when($filters['actor_id'] ?? null, fn (Builder $query, int $actorId) => $query->where('actor_user_id', $actorId))
            ->when($filters['subject_id'] ?? null, fn (Builder $query, int $subjectId) => $query->where('subject_user_id', $subjectId))
            ->when($filters['from'] ?? null, fn (Builder $query, string $date) => $query->where('occurred_at', '>=', CarbonImmutable::parse($date, 'Asia/Manila')->startOfDay()->utc()))
            ->when($filters['to'] ?? null, fn (Builder $query, string $date) => $query->where('occurred_at', '<=', CarbonImmutable::parse($date, 'Asia/Manila')->endOfDay()->utc()))
            ->when($filters['q'] ?? null, function (Builder $query, string $search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(function (Builder $query) use ($like): void {
                    $query->where('event_type', 'like', $like)
                        ->orWhere('event_domain', 'like', $like)
                        ->orWhere('actor_snapshot->name', 'like', $like)
                        ->orWhere('subject_snapshot->name', 'like', $like)
                        ->orWhere('department_snapshot->name', 'like', $like);
                    if (DB::connection()->getDriverName() === 'pgsql') {
                        $query->orWhereRaw('details::text ILIKE ?', [$like]);
                    } else {
                        $query->orWhere('details', 'like', $like);
                    }
                });
            })
            ->orderByDesc('occurred_at')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return view('system-history.index', compact('events', 'filters', 'domains', 'eventTypes', 'departmentOptions', 'available', 'presenter'));
    }

    public function show(int $eventId, Request $request, SystemHistoryAccess $access, SystemHistoryPresenter $presenter): View
    {
        abort_unless(Schema::hasTable('system_history_events'), 404);

        $event = $access->queryFor($request->user())->with([])->findOrFail($eventId);

        return view('system-history.show', compact('event', 'presenter'));
    }

    private function authorizedDepartmentIds(\App\Models\User $viewer): ?array
    {
        if (in_array($viewer->role, [StaffRole::SuperAdmin, StaffRole::Admin], true)) {
            return null;
        }
        if ($viewer->role === StaffRole::Cr) {
            $department = Department::customerRelations();
            return $department ? [$department->id] : [];
        }

        return $viewer->department_id === null ? [] : [$viewer->department_id];
    }
}
