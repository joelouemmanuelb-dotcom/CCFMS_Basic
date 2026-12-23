<?php

namespace App\Http\Controllers;

use App\Enums\StaffRole;
use App\Models\CustomerRelationsPermissionGrant;
use App\Models\Department;
use App\Models\User;
use App\Services\SystemHistoryWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CustomerRelationsPermissionController extends Controller
{
    public const SCOPES = [
        'review_queue' => 'Review queue',
        'completion_reviews' => 'Completion reviews',
        'resolution_reports' => 'Resolution Reports',
        'review_history' => 'Review history',
        'customer_communication' => 'Customer communication',
        'department_events' => 'CR department events',
        'communications_send' => 'Send announcements and memos',
        'warnings_send' => 'Issue warnings',
        'tickets_review_queue' => 'Review ticket queue',
        'ticket_intake_create' => 'Create ticket intake',
        'ticket_access_links_manage' => 'Manage ticket access links',
        'ticket_invalid_submissions_manage' => 'Manage invalid ticket submissions',
        'ticket_relationships_manage' => 'Manage ticket relationships',
    ];

    public function index(Request $request, User $user): View
    {
        abort_unless($request->user()->can('manage-customer-relations-permissions', $user), 403);
        $grants = CustomerRelationsPermissionGrant::query()->where('user_id', $user->id)->with(['grantor:id,name', 'revoker:id,name'])->latest('granted_at')->paginate(30);
        $department = Department::customerRelations();
        $canGrant = $user->is_active && in_array($user->role, [StaffRole::DepartmentStaff, StaffRole::Cr], true) && $department !== null && (int) $user->department_id === (int) $department->id;

        return view('customer-relations.permissions', ['staff' => $user, 'grants' => $grants, 'scopes' => self::SCOPES, 'canGrant' => $canGrant]);
    }

    public function store(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->can('manage-customer-relations-permissions', $user), 403);
        $data = $request->validate(['scope' => ['required', Rule::in(array_keys(self::SCOPES))], 'reason' => ['required', 'string', 'min:10', 'max:5000']]);
        $department = Department::customerRelations();
        abort_unless($department?->is_active, 409, 'Customer Relations department is unavailable.');
        abort_unless($user->is_active && in_array($user->role, [StaffRole::DepartmentStaff, StaffRole::Cr], true) && (int) $user->department_id === (int) $department->id, 403);

        DB::transaction(function () use ($request, $user, $data, $department): void {
            $target = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($request->user()->can('manage-customer-relations-permissions', $target), 403);
            abort_unless($target->is_active && in_array($target->role, [StaffRole::DepartmentStaff, StaffRole::Cr], true) && (int) $target->department_id === (int) $department->id, 403);
            abort_if(CustomerRelationsPermissionGrant::query()->where('user_id', $target->id)->where('department_id', $department->id)->where('scope', $data['scope'])->where('status', 'active')->exists(), 409, 'This permission is already active.');
            $grant = CustomerRelationsPermissionGrant::create([
                'user_id' => $target->id, 'department_id' => $department->id, 'scope' => $data['scope'],
                'granted_by' => $request->user()->id, 'grant_reason' => $data['reason'], 'granted_at' => now('UTC'), 'status' => 'active',
            ]);
            app(SystemHistoryWriter::class)->record(
                'permission.granted',
                $request->user(),
                $target,
                details: ['grant_id' => $grant->id, 'scope' => $grant->scope],
                department: $department,
                source: $grant,
            );
        });

        return back()->with('status', 'Scoped Customer Relations permission granted.');
    }

    public function revoke(Request $request, User $user, CustomerRelationsPermissionGrant $grant): RedirectResponse
    {
        abort_unless($request->user()->can('manage-customer-relations-permissions', $user), 403);
        abort_unless($grant->user_id === $user->id, 404);
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:5000']]);

        DB::transaction(function () use ($request, $grant, $data): void {
            $locked = CustomerRelationsPermissionGrant::query()->lockForUpdate()->findOrFail($grant->id);
            abort_if($locked->status !== 'active', 409, 'This permission has already been revoked.');
            $locked->update(['status' => 'revoked', 'revoked_by' => $request->user()->id, 'revocation_reason' => $data['reason'], 'revoked_at' => now('UTC')]);
            $subject = User::query()->findOrFail($locked->user_id);
            $department = Department::query()->find($locked->department_id);
            app(SystemHistoryWriter::class)->record(
                'permission.revoked',
                $request->user(),
                $subject,
                details: ['grant_id' => $locked->id, 'scope' => $locked->scope],
                department: $department,
                source: $locked,
                deduplicationKey: 'customer-relations-grant:'.$locked->id.':revoked',
            );
        });

        return back()->with('status', 'Scoped Customer Relations permission revoked.');
    }
}
