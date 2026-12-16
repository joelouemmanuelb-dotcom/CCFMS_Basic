<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\User;
use App\Services\SystemHistoryAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class SuperAdminDashboardController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('access-super-admin-dashboard'), 403);

        $totalStaff = User::query()->count();
        $activeStaff = User::query()->where('is_active', true)->count();
        $inactiveStaff = User::query()->where('is_active', false)->count();
        $totalDepartments = Department::query()->count();
        $recentActivity = Schema::hasTable('system_history_events')
            ? app(SystemHistoryAccess::class)->queryFor($request->user())->orderByDesc('occurred_at')->orderByDesc('id')->limit(5)->get()
            : collect();

        return view('dashboard', compact(
            'totalStaff',
            'activeStaff',
            'inactiveStaff',
            'totalDepartments',
            'recentActivity',
        ));
    }
}
