<?php

namespace App\Http\Controllers;

use App\Enums\StaffRole;
use App\Models\AdminAccountChangeRequest;
use App\Models\Department;
use App\Models\StaffGovernanceAudit;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminAccountChangeRequestController extends Controller
{
    public function index(Request $request): View
    {
        $actor = $request->user();
        abort_unless($actor->is_active && in_array($actor->role, [StaffRole::Admin, StaffRole::SuperAdmin], true), 403);

        $query = AdminAccountChangeRequest::query()
            ->with(['target:id,name,employee_id,username,email,department_id,role,is_active', 'requester:id,name,role', 'reviewer:id,name'])
            ->latest('created_at')->latest('id');

        if ($actor->role === StaffRole::Admin) {
            $query->where('requester_id', $actor->id);
        }

        $pending = (clone $query)->where('status', 'pending')->paginate(15, ['*'], 'pending_page')->withQueryString();
        $history = (clone $query)->whereIn('status', ['approved', 'rejected', 'stale'])->paginate(15, ['*'], 'history_page')->withQueryString();
        $departments = Department::query()->get(['id', 'name'])->keyBy('id');
        $isReviewer = $actor->role === StaffRole::SuperAdmin;

        return view('admin-account-change-requests.index', compact('pending', 'history', 'departments', 'isReviewer'));
    }

    public function create(Request $request, User $user): View
    {
        $target = $user;
        $this->authorizeSubmission($request->user(), $target);

        return view('admin-account-change-requests.create', [
            'target' => $target->load('department'),
            'values' => $this->snapshot($target),
            'departments' => Department::availableForStaffAssignment()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, User $user): RedirectResponse
    {
        $target = $user;
        $actor = $request->user();
        $this->authorizeSubmission($actor, $target);
        $data = $request->validate([
            'employee_id' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'reason' => ['required', 'string', 'min:10', 'max:5000'],
            'target_user_id' => ['prohibited'],
            'requester_id' => ['prohibited'],
            'role' => ['prohibited'],
            'is_active' => ['prohibited'],
            'password' => ['prohibited'],
            'decision' => ['prohibited'],
        ]);

        $requestedValues = $this->normalizeValues($data);
        $beforeValues = $this->snapshot($target);
        if ($beforeValues === $requestedValues) {
            throw ValidationException::withMessages(['name' => 'Change at least one account field before submitting the request.']);
        }

        $this->validateIdentifiers($requestedValues, $target->id);
        $this->validateDepartment((int) $requestedValues['department_id'], $target->department_id);

        try {
            $item = DB::transaction(function () use ($actor, $target, $requestedValues, $beforeValues, $data): AdminAccountChangeRequest {
                $accountIds = [$actor->id, $target->id];
                sort($accountIds);
                $lockedAccounts = User::query()->whereKey($accountIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $lockedActor = $lockedAccounts->get($actor->id);
                $lockedTarget = $lockedAccounts->get($target->id);
                abort_if($lockedActor === null || $lockedTarget === null, 404);
                $this->authorizeSubmission($lockedActor, $lockedTarget);
                $lockedBefore = $this->snapshot($lockedTarget);
                if ($lockedBefore !== $beforeValues) {
                    throw ValidationException::withMessages(['target' => 'The target account changed while this request was being submitted. Reload and review the current values.']);
                }

                if (AdminAccountChangeRequest::query()->pending()
                    ->where('target_user_id', $lockedTarget->id)
                    ->where('category', AdminAccountChangeRequest::CATEGORY)
                    ->exists()) {
                    throw ValidationException::withMessages(['target' => 'A pending account change request already exists for this Admin.']);
                }

                $this->validateIdentifiers($requestedValues, $lockedTarget->id);
                $this->validateDepartment((int) $requestedValues['department_id'], $lockedTarget->department_id);

                $item = AdminAccountChangeRequest::query()->create([
                    'target_user_id' => $lockedTarget->id,
                    'requester_id' => $lockedActor->id,
                    'category' => AdminAccountChangeRequest::CATEGORY,
                    'before_values' => $lockedBefore,
                    'requested_values' => $requestedValues,
                    'reason' => trim($data['reason']),
                    'status' => 'pending',
                ]);

                $this->recordAudit($lockedActor, $lockedTarget, $item, 'staff.admin_change_request_submitted', $lockedBefore, $requestedValues, $item->reason);

                return $item;
            });
        } catch (QueryException $exception) {
            if (! str_contains($exception->getMessage(), 'admin_account_change_requests_one_pending_category')) {
                throw $exception;
            }
            throw ValidationException::withMessages(['target' => 'A pending account change request already exists for this Admin.']);
        }

        return to_route('admin-account-change-requests.index')->with('status', 'Change request submitted. The account remains unchanged until a Super Admin approves it.');
    }

    public function review(Request $request, AdminAccountChangeRequest $adminAccountChangeRequest): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('review-admin-account-change-requests', $adminAccountChangeRequest), 403);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'explanation' => ['nullable', 'string', 'max:5000'],
            'employee_id' => ['prohibited'],
            'name' => ['prohibited'],
            'username' => ['prohibited'],
            'email' => ['prohibited'],
            'department_id' => ['prohibited'],
            'target_user_id' => ['prohibited'],
            'requester_id' => ['prohibited'],
            'role' => ['prohibited'],
            'is_active' => ['prohibited'],
            'password' => ['prohibited'],
        ]);

        $result = DB::transaction(function () use ($actor, $adminAccountChangeRequest, $data): array {
            $item = AdminAccountChangeRequest::query()->lockForUpdate()->findOrFail($adminAccountChangeRequest->id);
            $reviewer = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($reviewer->can('review-admin-account-change-requests', $item), 403);
            abort_unless($item->status === 'pending', 409, 'This request has already been reviewed.');

            $target = User::query()->lockForUpdate()->find($item->target_user_id);
            abort_if($target === null, 409, 'The target account no longer exists.');
            $requester = User::query()->lockForUpdate()->find($item->requester_id);
            $currentValues = $this->snapshot($target);

            if ($data['decision'] === 'rejected') {
                $explanation = trim((string) ($data['explanation'] ?? ''));
                $item->update([
                    'status' => 'rejected',
                    'reviewer_id' => $reviewer->id,
                    'reviewed_at' => now('UTC'),
                    'review_explanation' => $explanation !== '' ? $explanation : null,
                ]);
                $this->recordAudit($reviewer, $target, $item, 'staff.admin_change_request_rejected', $currentValues, $item->requested_values, $this->decisionAuditReason($item, $explanation));

                return ['status' => 'rejected'];
            }

            $staleReason = $this->staleReason($item, $target, $requester, $currentValues);
            $requestedValues = null;
            if ($staleReason === null) {
                try {
                    $requestedValues = $this->validatedStoredValues($item, $target);
                    $this->validateIdentifiers($requestedValues, $target->id);
                    $this->validateDepartment((int) $requestedValues['department_id'], $target->department_id);
                } catch (ValidationException) {
                    $staleReason = 'The requested values are no longer valid for this account; this request is stale and was not applied.';
                }
            }

            if ($staleReason !== null) {
                $explanation = trim((string) ($data['explanation'] ?? ''));
                $storedExplanation = $explanation === '' ? $staleReason : $staleReason.' '.$explanation;
                $item->update([
                    'status' => 'stale',
                    'reviewer_id' => $reviewer->id,
                    'reviewed_at' => now('UTC'),
                    'review_explanation' => $storedExplanation,
                ]);
                $this->recordAudit($reviewer, $target, $item, 'staff.admin_change_request_stale', $currentValues, $item->requested_values, $this->decisionAuditReason($item, $storedExplanation));

                return ['status' => 'stale', 'reason' => $staleReason];
            }

            // A successful validation above guarantees these stored values are safe to apply.
            $requestedValues ??= [];

            $beforeApply = $currentValues;
            $target->fill($requestedValues);
            $target->save();
            $afterApply = $this->snapshot($target->refresh());

            $explanation = trim((string) ($data['explanation'] ?? ''));
            $item->update([
                'status' => 'approved',
                'reviewer_id' => $reviewer->id,
                'reviewed_at' => now('UTC'),
                'review_explanation' => $explanation !== '' ? $explanation : null,
            ]);

            $auditReason = $this->decisionAuditReason($item, $explanation);
            if (array_intersect(['employee_id', 'name', 'username', 'email'], array_keys(array_diff_assoc($afterApply, $beforeApply))) !== []) {
                $this->recordAudit($reviewer, $target, $item, 'staff.identity_updated', $beforeApply, $afterApply, $item->reason);
            }
            if ($beforeApply['department_id'] !== $afterApply['department_id']) {
                $this->recordAudit($reviewer, $target, $item, 'staff.department_changed', $beforeApply, $afterApply, $item->reason);
            }
            $this->recordAudit($reviewer, $target, $item, 'staff.admin_change_request_approved', $beforeApply, $afterApply, $auditReason);

            return ['status' => 'approved'];
        });

        if ($result['status'] === 'stale') {
            return back()->withErrors(['decision' => $result['reason']]);
        }

        return to_route('admin-account-change-requests.index')->with('status', $result['status'] === 'approved' ? 'Change request approved and applied.' : 'Change request rejected.');
    }

    private function authorizeSubmission(?User $actor, User $target): void
    {
        abort_unless($actor !== null && $actor->can('submit-admin-account-change-requests'), 403);
        abort_unless($target->role === StaffRole::Admin && $target->is_active && ! $actor->is($target), 404);
    }

    private function snapshot(User $user): array
    {
        return [
            'employee_id' => $user->employee_id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'department_id' => $user->department_id === null ? null : (int) $user->department_id,
        ];
    }

    private function normalizeValues(array $data): array
    {
        return [
            'employee_id' => trim($data['employee_id']),
            'name' => trim($data['name']),
            'username' => trim($data['username']),
            'email' => trim($data['email']),
            'department_id' => (int) $data['department_id'],
        ];
    }

    private function validateIdentifiers(array $values, int $ignoreUserId): void
    {
        $normalized = [
            'employee_id' => $values['employee_id'],
            'username' => $values['username'],
            'email' => $values['email'],
        ];

        foreach ($normalized as $field => $value) {
            $needle = mb_strtolower(trim($value));
            $conflict = User::query()->where('id', '<>', $ignoreUserId)
                ->where(function ($query) use ($needle): void {
                    foreach (['employee_id', 'username', 'email'] as $column) {
                        $query->orWhereRaw("LOWER($column) = ?", [$needle]);
                    }
                })->exists();

            if ($conflict) {
                throw ValidationException::withMessages([$field => 'This value conflicts with an existing staff identifier.']);
            }
        }

        if (User::identifiersConflict($values['employee_id'], $values['username'], $values['email'], $ignoreUserId)) {
            throw ValidationException::withMessages(['employee_id' => 'Employee ID, username, and email must be unique across all staff identifiers.']);
        }
    }

    private function validateDepartment(int $departmentId, ?int $existingDepartmentId): Department
    {
        $department = Department::query()->lockForUpdate()->find($departmentId);
        if ($department === null) {
            throw ValidationException::withMessages(['department_id' => 'Please select a valid department.']);
        }

        if ($department->isUnmarkedCustomerRelationsDuplicate() && $departmentId !== (int) $existingDepartmentId) {
            throw ValidationException::withMessages(['department_id' => 'Choose the marked Customer Relations department for new assignments.']);
        }

        if (! $department->is_active && $departmentId !== (int) $existingDepartmentId) {
            throw ValidationException::withMessages(['department_id' => 'Assignments require an active department.']);
        }

        return $department;
    }

    private function staleReason(AdminAccountChangeRequest $item, User $target, ?User $requester, array $currentValues): ?string
    {
        if ($requester === null || ! $requester->is_active || $requester->role !== StaffRole::Admin) {
            return 'The requesting Admin is no longer active and eligible; this request is stale.';
        }
        if (! $target->is_active || $target->role !== StaffRole::Admin) {
            return 'The target account is no longer an active Admin; this request is stale.';
        }
        $beforeValues = $this->normalizeSnapshot($item->before_values);
        if ($beforeValues === null || $currentValues !== $beforeValues) {
            return 'The target account changed after submission; this request is stale and was not applied.';
        }
        $requestedKeys = is_array($item->requested_values) ? array_keys($item->requested_values) : [];
        $expectedKeys = AdminAccountChangeRequest::ALLOWED_FIELDS;
        sort($requestedKeys);
        sort($expectedKeys);
        if ($item->category !== AdminAccountChangeRequest::CATEGORY || $requestedKeys !== $expectedKeys) {
            return 'The stored request values are invalid; this request is stale and was not applied.';
        }

        return null;
    }

    private function validatedStoredValues(AdminAccountChangeRequest $item, User $target): array
    {
        $values = $item->requested_values;
        $validator = Validator::make($values, [
            'employee_id' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
        ]);
        if ($validator->fails()) {
            throw ValidationException::withMessages(['decision' => 'The stored request values are no longer valid. Reject this request and ask the Admin to submit a new one.']);
        }

        $values = $this->normalizeValues($validator->validated());
        if ($values === $this->snapshot($target)) {
            throw ValidationException::withMessages(['decision' => 'The requested values no longer change the target account. Reject this request.']);
        }

        return $values;
    }

    private function normalizeSnapshot(mixed $values): ?array
    {
        if (! is_array($values)) {
            return null;
        }

        $keys = array_keys($values);
        $expectedKeys = AdminAccountChangeRequest::ALLOWED_FIELDS;
        sort($keys);
        sort($expectedKeys);
        if ($keys !== $expectedKeys) {
            return null;
        }
        foreach (['employee_id', 'name', 'username', 'email'] as $field) {
            if (! is_string($values[$field])) {
                return null;
            }
        }
        if ($values['department_id'] !== null && ! is_numeric($values['department_id'])) {
            return null;
        }

        return [
            'employee_id' => $values['employee_id'],
            'name' => $values['name'],
            'username' => $values['username'],
            'email' => $values['email'],
            'department_id' => $values['department_id'] === null ? null : (int) $values['department_id'],
        ];
    }

    private function recordAudit(User $actor, User $target, AdminAccountChangeRequest $item, string $action, ?array $before, ?array $after, ?string $reason): void
    {
        $before = $before === null ? null : $this->normalizeSnapshot($before);
        if ($after !== null) {
            $after = $this->normalizeSnapshot($after) ?? [];
            $after['_request'] = [
                'id' => $item->id,
                'requester_id' => $item->requester_id,
                'reviewer_id' => $item->reviewer_id,
            ];
        }

        StaffGovernanceAudit::record($actor, $target, $action, $before, $after, $reason);
    }

    private function decisionAuditReason(AdminAccountChangeRequest $item, string $explanation): string
    {
        $decision = trim($explanation) !== '' ? trim($explanation) : 'No additional decision explanation provided.';

        return 'Request reason: '.$item->reason.' Decision explanation: '.$decision;
    }
}
