<?php

namespace App\Http\Controllers;

use App\Enums\StaffRole;
use App\Models\Department;
use App\Models\User;
use App\Services\SystemHistoryAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class RoleDashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        if ($user->role === StaffRole::SuperAdmin) {
            return app(SuperAdminDashboardController::class)->index($request);
        }

        abort_unless($user->is_active, 403);

        if ($user->role === StaffRole::Admin) {
            return view('dashboards.admin', [
                'totalStaff' => User::query()->count(),
                'activeStaff' => User::query()->where('is_active', true)->count(),
                'departments' => Department::query()->withCount('staff')->orderBy('name')->get(),
                'recentActivity' => $this->recentActivity($user),
            ]);
        }

        if ($user->role === StaffRole::Cr) {
            return view('dashboards.customer-relations', [
                'department' => $user->department,
                'workspaceRoutes' => [
                    ['Review queue', 'cr.review-queue', 'Cross-department submissions awaiting review'],
                    ['Completion reviews', 'cr.completion-reviews', 'Completion review workspace'],
                    ['Resolution Reports', 'cr.resolution-reports', 'Report review workspace'],
                    ['Review history', 'cr.review-history', 'Previous decisions and revisions'],
                    ['Customer communication', 'cr.customer-communication', 'Communication history'],
                    ['CR department events', 'cr.department-events', 'Events assigned to Customer Relations'],
                ],
                'recentActivity' => $this->recentActivity($user),
            ]);
        }

        abort_unless($user->role === StaffRole::DepartmentStaff && $user->department_id !== null, 403);

        return view('dashboards.department-staff', [
            'department' => $user->department,
            'departmentStaffCount' => User::query()->where('department_id', $user->department_id)->where('is_active', true)->count(),
            'crScopes' => [
                ['Review queue', 'cr.review-queue', 'review_queue'],
                ['Completion reviews', 'cr.completion-reviews', 'completion_reviews'],
                ['Resolution Reports', 'cr.resolution-reports', 'resolution_reports'],
                ['Review history', 'cr.review-history', 'review_history'],
                ['Customer communication', 'cr.customer-communication', 'customer_communication'],
                ['CR department events', 'cr.department-events', 'department_events'],
            ],
            'recentActivity' => $this->recentActivity($user),
        ]);
    }

    private function recentActivity(User $user): \Illuminate\Support\Collection
    {
        if (! Schema::hasTable('system_history_events')) {
            return collect();
        }

        return app(SystemHistoryAccess::class)->queryFor($user)
            ->orderByDesc('occurred_at')->orderByDesc('id')->limit(5)->get();
    }
}
