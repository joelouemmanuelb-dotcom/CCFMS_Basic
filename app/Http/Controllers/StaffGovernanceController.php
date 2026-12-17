<?php

namespace App\Http\Controllers;

use App\Enums\StaffRole;
use App\Models\Department;
use App\Models\CustomerRelationsPermissionGrant;
use App\Models\Conversation;
use App\Services\SystemHistoryWriter;
use App\Models\StaffGovernanceAudit;
use App\Models\StaffGovernanceRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class StaffGovernanceController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('view-governance-audit'), 403);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in(array_merge(['all'], array_map(fn (StaffRole $role) => $role->value, StaffRole::cases())))],
            'status' => ['nullable', Rule::in(['all', 'active', 'inactive'])],
        ]);

        $canViewSuperAdmins = in_array($request->user()->role, [StaffRole::Admin, StaffRole::SuperAdmin], true);

        $staff = User::query()
            ->when(! $canViewSuperAdmins, fn ($query) => $query->where('role', '<>', StaffRole::SuperAdmin->value))
            ->when(isset($filters['search']) && $filters['search'] !== '', function ($query) use ($filters): void {
                $search = $filters['search'];
                $query->where(function ($query) use ($search): void {
                    foreach (['name', 'employee_id', 'username', 'email'] as $column) {
                        $query->orWhere($column, 'like', '%'.$search.'%');
                    }
                });
            })
            ->when(($filters['role'] ?? 'all') !== 'all', fn ($query) => $query->where('role', $filters['role']))
            ->when(($filters['status'] ?? 'all') !== 'all', fn ($query) => $query->where('is_active', $filters['status'] === 'active'))
            ->with('department')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('staff.index', compact('staff', 'filters'));
    }

    public function edit(Request $request, User $user): View
    {
        abort_unless($request->user()->can('manage-staff-identity', $user), 404);

        return view('staff.edit', [
            'staff' => $user->load('department'),
            'departments' => Department::availableForStaffAssignment()->orderBy('name')->get(),
            'customerRelationsDepartment' => Department::customerRelations(),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('create-staff-accounts'), 403);

        return view('staff.create', [
            'departments' => Department::availableForStaffAssignment()->orderBy('name')->get(),
            'customerRelationsDepartment' => Department::customerRelations(),
        ]);
    }

    public function governanceIndex(Request $request): View
    {
        abort_unless($request->user()->can('view-governance-audit'), 403);
        $pending = StaffGovernanceRequest::with(['target', 'requester'])->where('status', 'pending')->latest()->paginate(15, ['*'], 'pending_page')->withQueryString();
        $history = StaffGovernanceRequest::with(['target', 'requester', 'reviewer'])->where('status', '<>', 'pending')->latest()->paginate(15, ['*'], 'history_page')->withQueryString();
        $audits = StaffGovernanceAudit::query()
            ->visibleInGovernanceHistoryTo($request->user())
            ->with(['actor', 'target'])
            ->latest()->paginate(50, ['*'], 'audit_page')->withQueryString();
        $candidates = $request->user()->can('submit-promotion-requests')
            ? User::query()->where('is_active', true)->where('role', '<>', StaffRole::SuperAdmin->value)->orderBy('name')->get()
            : collect();

        if ($request->user()->role === StaffRole::Admin) {
            foreach ([$pending, $history] as $collection) foreach ($collection as $item) {
                if ($item->target?->role === StaffRole::SuperAdmin) $item->setRelation('target', null);
                if ($item->reviewer?->role === StaffRole::SuperAdmin) $item->setRelation('reviewer', null);
                if ($item->requester?->role === StaffRole::SuperAdmin) $item->setRelation('requester', null);
            }
            foreach ($audits as $audit) {
                $restrictedTarget = $audit->target?->role === StaffRole::SuperAdmin
                    || ($audit->before_values['role'] ?? null) === StaffRole::SuperAdmin->value
                    || ($audit->after_values['role'] ?? null) === StaffRole::SuperAdmin->value;
                if ($restrictedTarget) {
                    $audit->before_values = null;
                    $audit->after_values = null;
                    $audit->reason = null;
                    $audit->setRelation('target', null);
                }
                if ($audit->actor?->role === StaffRole::SuperAdmin) $audit->setRelation('actor', null);
            }
        }
        return view('governance.index', compact('pending', 'history', 'audits', 'candidates'));
    }

    public function storeRequest(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('submit-promotion-requests'), 403);
        $data = $request->validate([
            'target_user_id' => ['required', 'integer', 'exists:users,id'],
            'type' => ['required', Rule::in(['admin_promotion', 'super_admin_recommendation'])],
            'reason' => ['required', 'string', 'min:10', 'max:5000'],
        ]);
        $user = User::query()->whereKey($data['target_user_id'])->where('role', '<>', StaffRole::SuperAdmin->value)->firstOrFail();
        $request->merge(['type' => $data['type'], 'reason' => $data['reason']]);

        return $this->requestPromotion($request, $user);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('create-staff-accounts'), 403);
        $data = $request->validate([
            'employee_id' => ['required','string','max:255'], 'name' => ['required','string','max:255'],
            'username' => ['required','string','max:255'], 'email' => ['required','email','max:255'],
            'password' => ['required','string','min:12'], 'role' => ['required', Rule::enum(StaffRole::class)],
            'department_id' => ['nullable','integer','exists:departments,id'],
        ]);
        $this->assertUniqueIdentifiers($data);
        $data['department_id'] = $this->departmentForRole($data['role'], $data['department_id'] ?? null);
        DB::transaction(function () use ($request, $data): void {
            $user = User::create($data + ['is_active' => true]);
            $this->audit($request, $user, 'staff.created', null, $this->safe($user));
        });
        return to_route('staff.index')->with('status', 'Staff account created.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('protect-super-admin-account', $user), 404);
        abort_unless($actor->can('manage-staff-identity', $user), 404);
        $data = $request->validate([
            'employee_id' => ['required','string','max:255'], 'name' => ['required','string','max:255'],
            'username' => ['required','string','max:255'], 'email' => ['required','email','max:255'],
            'role' => ['required', Rule::enum(StaffRole::class)], 'department_id' => ['nullable','integer','exists:departments,id'],
            'reason' => ['nullable','string','min:10','max:5000'],
        ]);
        $this->assertUniqueIdentifiers($data, $user->id);
        if ($actor->role === StaffRole::Admin) {
            abort_if($data['role'] === StaffRole::SuperAdmin->value, 403);
            abort_if($data['role'] === StaffRole::Cr->value && $user->role !== StaffRole::Cr, 403, 'Customer Relations role assignment requires Super Admin authority.');
            abort_if($data['role'] === StaffRole::Admin->value && $user->role !== StaffRole::Admin, 403, 'Admin promotion requires Super Admin approval.');
            abort_if($user->role === StaffRole::SuperAdmin, 404);
        }
        DB::transaction(function () use ($request, $user, $data): void {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_unless($request->user()->can('protect-super-admin-account', $user), 404);
            abort_unless($request->user()->can('manage-staff-identity', $user), 404);
            if ($request->user()->role === StaffRole::Admin) {
                abort_if($data['role'] === StaffRole::SuperAdmin->value, 403);
                abort_if($data['role'] === StaffRole::Cr->value && $user->role !== StaffRole::Cr, 403, 'Customer Relations role assignment requires Super Admin authority.');
                abort_if($data['role'] === StaffRole::Admin->value && $user->role !== StaffRole::Admin, 403);
            }
            $before = $this->safe($user);
            $unchangedRoleDepartment = $user->role->value === $data['role'] ? $user->department_id : null;
            $departmentId = $this->departmentForRole($data['role'], $data['department_id'] ?? null, $unchangedRoleDepartment);
            $roleChanged = $before['role'] !== $data['role'];
            $departmentChanged = $before['department_id'] !== ($departmentId === null ? null : (int) $departmentId);
            $data['department_id'] = $departmentId;
            if ($roleChanged) abort_unless($request->user()->can('manage-staff-roles', $user), 404);
            if ($departmentChanged) abort_unless($request->user()->can('manage-staff-departments', $user), 404);
            if (($roleChanged || $departmentChanged) && blank($data['reason'] ?? null)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['reason' => 'A justification of at least 10 characters is required for role or department changes.']);
            }
            $user->update($data);
            if (($departmentChanged || $roleChanged) && Schema::hasTable('customer_relations_permission_grants')) {
                CustomerRelationsPermissionGrant::query()->where('user_id', $user->id)->where('status', 'active')->update([
                    'status' => 'revoked', 'revoked_by' => $request->user()->id,
                    'revocation_reason' => $departmentChanged ? 'Automatically revoked after department transfer; review before granting new access.' : 'Automatically revoked after staff role change.',
                    'revoked_at' => now('UTC'), 'updated_at' => now('UTC'),
                ]);
            }
            $after = $this->safe($user->refresh());
            if (array_filter(['name','employee_id','username','email'], fn (string $key): bool => $before[$key] !== $after[$key]) !== []) {
                $this->audit($request, $user, 'staff.identity_updated', $before, $after);
            }
            if ($before['role'] !== $after['role']) $this->audit($request,$user,'staff.role_changed',$before,$after,$data['reason'] ?? null);
            if ($before['department_id'] !== $after['department_id']) $this->audit($request,$user,'staff.department_changed',$before,$after,$data['reason'] ?? null);
        });
        return to_route('staff.edit', $user)->with('status', 'Staff account updated.');
    }

    public function activation(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('protect-super-admin-account', $user), 404);
        abort_unless($actor->can('manage-staff-activation', $user), 403);
        $data = $request->validate(['reason' => ['required','string','min:10','max:5000']]);
        DB::transaction(function () use ($request, $user, $data): void {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_unless($request->user()->can('protect-super-admin-account', $user), 404);
            abort_unless($request->user()->can('manage-staff-activation', $user), 403);
            $before = $this->safe($user);
            $user->is_active = ! $user->is_active;
            $user->save();
            if (! $user->is_active && Schema::hasTable('conversations')) {
                $archivedCount = Conversation::query()->where(fn ($query) => $query->where('participant_one_id', $user->id)->orWhere('participant_two_id', $user->id))
                    ->where('is_archived', false)->count();
                Conversation::query()->where(fn ($query) => $query->where('participant_one_id', $user->id)->orWhere('participant_two_id', $user->id))
                    ->where('is_archived', false)->update([
                        'is_archived' => true, 'is_restricted' => true, 'state_actor_id' => $request->user()->id,
                        'state_reason' => 'Archived because a conversation participant account was deactivated.',
                        'state_changed_at' => now('UTC'), 'updated_at' => now('UTC'),
                    ]);
                if ($archivedCount > 0) {
                    app(SystemHistoryWriter::class)->record('conversation.deactivation_archived', $request->user(), $user,
                        details: ['conversation_count' => $archivedCount, 'reason' => 'Conversations archived because a participant account was deactivated.'],
                        source: $user, deduplicationKey: 'conversation-deactivation:'.$user->id.':'.$user->updated_at->timestamp);
                }
            }
            if (! $user->is_active && Schema::hasTable('customer_relations_permission_grants')) {
                CustomerRelationsPermissionGrant::query()->where('user_id', $user->id)->where('status', 'active')->update([
                    'status' => 'revoked', 'revoked_by' => $request->user()->id,
                    'revocation_reason' => 'Automatically revoked when the staff account was deactivated.',
                    'revoked_at' => now('UTC'), 'updated_at' => now('UTC'),
                ]);
            }
            $this->audit($request,$user,$user->is_active ? 'staff.activated' : 'staff.deactivated',$before,$this->safe($user),$data['reason']);
        });
        if ($user->is($actor)) { auth()->logout(); $request->session()->invalidate(); $request->session()->regenerateToken(); return redirect()->route('login'); }
        return to_route('staff.edit', $user)->with('status', 'Staff account status updated.');
    }

    public function requestPromotion(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->can('submit-promotion-requests'), 403);
        abort_if($user->role === StaffRole::SuperAdmin, 404);
        $data = $request->validate(['type' => ['required', Rule::in(['admin_promotion','super_admin_recommendation'])], 'reason' => ['required','string','min:10','max:5000']]);
        DB::transaction(function () use ($request, $user, $data): void {
            $target = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_unless($target->is_active && $target->role !== StaffRole::SuperAdmin, 422, 'Target account is not eligible.');
            abort_if($data['type'] === 'admin_promotion' && $target->role === StaffRole::Admin, 422, 'Target is already an Admin.');
            abort_if(StaffGovernanceRequest::where('target_user_id',$target->id)->where('type',$data['type'])->where('status','pending')->exists(),422,'A matching request is already pending.');
            $item = StaffGovernanceRequest::create(['target_user_id'=>$target->id,'requester_id'=>$request->user()->id,'type'=>$data['type'],'reason'=>$data['reason'],'status'=>'pending']);
            $this->audit($request,$target,$data['type'] === 'admin_promotion' ? 'promotion.requested' : 'super_admin.recommended',null,['request_id'=>$item->id,'type'=>$data['type']],$data['reason']);
        });
        return to_route('governance-requests.index')->with('status','Request submitted for Super Admin review.');
    }

    public function review(Request $request, StaffGovernanceRequest $staffGovernanceRequest): RedirectResponse
    {
        abort_unless($request->user()->can('review-promotion-requests', $staffGovernanceRequest), 403);
        $data = $request->validate(['decision'=>['required',Rule::in(['approved','rejected'])],'explanation'=>['required','string','min:3','max:5000']]);
        DB::transaction(function () use ($request,$staffGovernanceRequest,$data): void {
            $item = StaffGovernanceRequest::whereKey($staffGovernanceRequest->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($item->status, ['pending','approved','rejected'], true), 422, 'Unknown request status.');
            abort_unless($item->status === 'pending', 409);
            abort_unless(in_array($item->type, ['admin_promotion','super_admin_recommendation'], true), 422, 'Unknown request type.');
            abort_if($item->requester_id === $request->user()->id, 403, 'You cannot review your own request.');
            $target = User::whereKey($item->target_user_id)->lockForUpdate()->first();
            abort_if($target === null, 422, 'The target account no longer exists.');
            $before = $this->safe($target);
            if ($data['decision'] === 'approved') {
                abort_if(! $target->is_active || $target->role === StaffRole::SuperAdmin, 422, 'The target account is no longer eligible.');
                abort_if($item->type === 'admin_promotion' && $target->role !== StaffRole::Cr && $target->role !== StaffRole::DepartmentStaff, 422, 'Target is no longer eligible for Admin promotion.');
                abort_if($item->type === 'super_admin_recommendation' && ! in_array($target->role, [StaffRole::Admin, StaffRole::Cr, StaffRole::DepartmentStaff], true), 422, 'Target is no longer eligible for Super Admin consideration.');
                if ($item->type === 'admin_promotion' && (! $target->department_id || ! Department::query()->whereKey($target->department_id)->where('is_active', true)->exists())) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['decision' => 'Assign the target to an active department before approving Admin promotion.']);
                }
                $target->role = $item->type === 'admin_promotion' ? StaffRole::Admin : StaffRole::SuperAdmin;
                if ($target->role === StaffRole::SuperAdmin) {
                    $target->department_id = null;
                }
                $target->save();
            }
            $item->update(['status'=>$data['decision'],'reviewer_id'=>$request->user()->id,'reviewed_at'=>now('UTC'),'review_explanation'=>$data['explanation']]);
            $this->audit($request,$target,$data['decision'] === 'approved' ? 'promotion.approved' : 'promotion.rejected',$before,$this->safe($target),$data['explanation']);
        });
        return to_route('governance-requests.index')->with('status','Decision recorded.');
    }

    private function departmentForRole(string $role, mixed $departmentId, ?int $existingDepartmentId = null): ?int
    {
        if ($role === StaffRole::SuperAdmin->value) {
            if ($departmentId !== null && $departmentId !== '') {
                throw \Illuminate\Validation\ValidationException::withMessages(['department_id' => 'Super Admin accounts cannot be assigned to a department.']);
            }
            return null;
        }

        if ($role === StaffRole::Cr->value) {
            $canonical = Department::customerRelations();
            if (! $canonical || ! $canonical->is_active) {
                throw \Illuminate\Validation\ValidationException::withMessages(['department_id' => 'The Customer Relations department is not available. Contact a Super Admin.']);
            }
            if ($departmentId !== null && $departmentId !== '' && (int) $departmentId !== (int) $canonical->id) {
                throw \Illuminate\Validation\ValidationException::withMessages(['department_id' => 'Customer Relations accounts must belong to the Customer Relations department.']);
            }
            return (int) $canonical->id;
        }

        if ($departmentId === null || $departmentId === '') {
            throw \Illuminate\Validation\ValidationException::withMessages(['department_id' => 'Please select a department for this account.']);
        }
        $department = Department::query()->find($departmentId);
        if (! $department) {
            throw \Illuminate\Validation\ValidationException::withMessages(['department_id' => 'Please select a valid department.']);
        }
        if ($department->isUnmarkedCustomerRelationsDuplicate()
            && ($existingDepartmentId === null || (int) $department->id !== (int) $existingDepartmentId)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['department_id' => 'Choose the marked Customer Relations department for new staff assignments.']);
        }
        if (! $department->is_active && (int) $departmentId !== $existingDepartmentId) {
            throw \Illuminate\Validation\ValidationException::withMessages(['department_id' => 'New staff assignments require an active department.']);
        }

        return (int) $department->id;
    }
    private function assertUniqueIdentifiers(array $data, ?int $ignoreId = null): void
    {
        $errors = [];
        $messages = [
            'employee_id' => 'This employee ID is already assigned to another staff account.',
            'username' => 'This username is already in use.',
            'email' => 'This email address is already registered.',
        ];
        foreach ($messages as $field => $message) {
            $value = mb_strtolower(trim((string) $data[$field]));
            $query = User::query()->when($ignoreId !== null, fn ($q) => $q->where('id', '<>', $ignoreId));
            $query->where(function ($q) use ($value): void {
                foreach (['employee_id', 'username', 'email'] as $column) $q->orWhereRaw("LOWER($column) = ?", [$value]);
            });
            if ($query->exists()) $errors[$field] = $message;
        }
        if ($errors !== []) {
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }
        if (User::identifiersConflict($data['employee_id'], $data['username'], $data['email'], $ignoreId)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['employee_id' => 'Employee ID, username, and email must be unique across all staff identifiers.']);
        }
    }
    private function safe(User $user): array { return ['employee_id'=>$user->employee_id,'name'=>$user->name,'username'=>$user->username,'email'=>$user->email,'role'=>$user->role?->value,'department_id'=>$user->department_id,'is_active'=>$user->is_active]; }
    private function audit(Request $request, ?User $target, string $action, ?array $before, ?array $after, ?string $reason=null): void
    {
        StaffGovernanceAudit::record($request->user(), $target, $action, $before, $after, $reason);
    }
}
