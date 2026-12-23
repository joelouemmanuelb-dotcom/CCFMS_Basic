<?php

namespace App\Providers;

use App\Enums\StaffRole;
use App\Enums\TicketPermissionScope;
use App\Models\AdminAccountChangeRequest;
use App\Models\CustomerRelationsPermissionGrant;
use App\Models\Department;
use App\Models\StaffGovernanceRequest;
use App\Models\Ticket;
use App\Models\User;
use App\Policies\TicketPolicy;
use App\Services\TicketAuthorization;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Route::bind('user', function (string $value): User {
            return User::query()->whereKey($value)
                ->where('role', '<>', StaffRole::SuperAdmin->value)
                ->firstOrFail();
        });

        Gate::before(function (User $user, string $ability, array $arguments = []): ?bool {
            if (! $user->is_active) {
                return false;
            }

            if (in_array($ability, ['manage-customer-relations-permissions', 'access-cr-scope', 'access-cr-review_queue', 'access-cr-completion_reviews', 'access-cr-resolution_reports', 'access-cr-review_history', 'access-cr-customer_communication', 'access-cr-department_events', 'submit-admin-account-change-requests', 'review-admin-account-change-requests', 'send-communications', 'view-ticket-queue', 'create-ticket-intake', 'manage-ticket-access-links', 'manage-ticket-invalid-submissions', 'manage-ticket-relationships'], true)) {
                return null;
            }

            $ticketPolicyAbility = in_array($ability, ['viewAny', 'view', 'manageCrGrants', 'lifecycle', 'assignment', 'followUp', 'priority', 'viewResolutionReports', 'manageResolutionReports', 'submitResolutionReport', 'verifyResolution', 'viewAnyResolutionVerifications'], true)
                && (($arguments[0] ?? null) === Ticket::class || ($arguments[0] ?? null) instanceof Ticket);
            if ($ticketPolicyAbility) {
                return null;
            }

            if (in_array($ability, ['manage-staff-identity', 'manage-staff-roles', 'manage-staff-departments', 'manage-staff-activation'], true)) {
                return null;
            }

            if ($user->hasRole(StaffRole::SuperAdmin) && $ability === 'review-promotion-requests' && ($arguments[0]->requester_id ?? null) === $user->id) {
                return false;
            }

            if ($user->hasRole(StaffRole::SuperAdmin) && $ability === 'submit-promotion-requests') {
                return false;
            }

            return $user->hasRole(StaffRole::SuperAdmin) ? true : null;
        });

        Gate::policy(Ticket::class, TicketPolicy::class);
        Gate::define('view-ticket-queue', fn (User $user): bool => app(TicketAuthorization::class)->canViewQueue($user));
        Gate::define('create-ticket-intake', fn (User $user): bool => app(TicketAuthorization::class)->canCreateIntake($user));
        Gate::define('manage-ticket-access-links', fn (User $user): bool => app(TicketAuthorization::class)->canUseCrScope($user, TicketPermissionScope::AccessLinksManage));
        Gate::define('manage-ticket-invalid-submissions', fn (User $user): bool => app(TicketAuthorization::class)->canUseCrScope($user, TicketPermissionScope::InvalidSubmissionsManage));
        Gate::define('manage-ticket-relationships', fn (User $user): bool => app(TicketAuthorization::class)->canUseCrScope($user, TicketPermissionScope::RelationshipsManage));

        Gate::define('create-staff-accounts', fn (User $user): bool => $user->is_active && $user->role === StaffRole::SuperAdmin);
        Gate::define('access-super-admin-dashboard', fn (User $user): bool => $user->is_active && $user->role === StaffRole::SuperAdmin);
        Gate::define('access-customer-relations-workspace', function (User $user): bool {
            if (! $user->is_active) {
                return false;
            }
            if (in_array($user->role, [StaffRole::SuperAdmin, StaffRole::Admin, StaffRole::Cr], true)) {
                return true;
            }
            $department = Department::customerRelations();

            return Schema::hasTable('customer_relations_permission_grants') && $user->role === StaffRole::DepartmentStaff && $department !== null && (int) $user->department_id === (int) $department->id
                && CustomerRelationsPermissionGrant::query()->where('user_id', $user->id)->where('department_id', $department->id)->where('status', 'active')->exists();
        });
        Gate::define('access-cr-scope', function (User $user, string $scope): bool {
            if (! $user->is_active) {
                return false;
            }
            if (in_array($user->role, [StaffRole::SuperAdmin, StaffRole::Admin, StaffRole::Cr], true)) {
                return true;
            }
            $department = Department::customerRelations();

            return Schema::hasTable('customer_relations_permission_grants') && $user->role === StaffRole::DepartmentStaff && $department !== null && (int) $user->department_id === (int) $department->id
                && CustomerRelationsPermissionGrant::query()->where('user_id', $user->id)->where('department_id', $department->id)->where('scope', $scope)->where('status', 'active')->exists();
        });
        foreach (['review_queue', 'completion_reviews', 'resolution_reports', 'review_history', 'customer_communication', 'department_events'] as $crScope) {
            Gate::define('access-cr-'.$crScope, fn (User $user): bool => $user->can('access-cr-scope', $crScope));
        }
        Gate::define('manage-customer-relations-permissions', function (User $actor, User $target): bool {
            $department = Department::customerRelations();
            if (! $actor->is_active || $actor->is($target) || ! in_array($target->role, [StaffRole::DepartmentStaff, StaffRole::Cr], true) || ! $department) {
                return false;
            }
            if ($actor->role === StaffRole::SuperAdmin) {
                return true;
            }

            return $target->is_active && (int) $target->department_id === (int) $department->id
                && $actor->role === StaffRole::Admin && (int) $actor->department_id === (int) $department->id;
        });
        Gate::define('access-admin-messaging', fn (User $user): bool => $user->is_active && in_array($user->role, [StaffRole::SuperAdmin, StaffRole::Admin], true));
        Gate::define('private-chat-oversight', fn (User $user): bool => $user->is_active && $user->role === StaffRole::SuperAdmin);
        Gate::define('send-communications', function (User $user): bool {
            if (! $user->is_active) {
                return false;
            }
            if (in_array($user->role, [StaffRole::SuperAdmin, StaffRole::Admin], true)) {
                return true;
            }

            return Schema::hasTable('customer_relations_permission_grants') && CustomerRelationsPermissionGrant::query()->where('user_id', $user->id)->where('department_id', $user->department_id)->where('scope', 'communications_send')->where('status', 'active')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now('UTC')))->exists();
        });
        Gate::define('send-warnings', function (User $user): bool {
            if (! $user->is_active) {
                return false;
            }
            if (in_array($user->role, [StaffRole::SuperAdmin, StaffRole::Admin], true)) {
                return true;
            }

            return Schema::hasTable('customer_relations_permission_grants') && CustomerRelationsPermissionGrant::query()->where('user_id', $user->id)->where('department_id', $user->department_id)->where('scope', 'warnings_send')->where('status', 'active')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now('UTC')))->exists();
        });
        Gate::define('send-any-communication', fn (User $user): bool => $user->can('send-communications') || $user->can('send-warnings'));
        Gate::define('view-pending-events', fn (User $user): bool => $user->is_active && $user->role === StaffRole::SuperAdmin);
        Gate::define('manage-departments', fn (User $user): bool => $user->is_active && $user->role === StaffRole::SuperAdmin);
        Gate::define('manage-staff-identity', fn (User $user, User $target): bool => $user->is_active
            && in_array($user->role, [StaffRole::SuperAdmin, StaffRole::Admin], true)
            && $target->role !== StaffRole::SuperAdmin
            && ! ($user->role === StaffRole::Admin && $target->role === StaffRole::Admin && ! $user->is($target)));
        Gate::define('manage-staff-roles', fn (User $user, User $target): bool => $user->can('manage-staff-identity', $target));
        Gate::define('manage-staff-departments', fn (User $user, User $target): bool => $user->can('manage-staff-identity', $target));
        Gate::define('submit-promotion-requests', fn (User $user): bool => $user->is_active && $user->role === StaffRole::Admin);
        Gate::define('submit-admin-account-change-requests', fn (User $user): bool => $user->is_active && $user->role === StaffRole::Admin);
        Gate::define('review-admin-account-change-requests', fn (User $user, AdminAccountChangeRequest $request): bool => $user->is_active && $user->role === StaffRole::SuperAdmin && $request->requester_id !== $user->id);
        Gate::define('review-promotion-requests', fn (User $user, StaffGovernanceRequest $request): bool => $user->is_active && $user->role === StaffRole::SuperAdmin && $request->requester_id !== $user->id);
        Gate::define('manage-staff-activation', fn (User $user, User $target): bool => $user->is_active && $target->role !== StaffRole::SuperAdmin && ($user->role === StaffRole::SuperAdmin || ($user->role === StaffRole::Admin && $target->role !== StaffRole::Admin)));
        Gate::define('protect-super-admin-account', fn (User $user, User $target): bool => $target->role !== StaffRole::SuperAdmin || $user->role === StaffRole::SuperAdmin);
        Gate::define('view-governance-audit', fn (User $user): bool => $user->is_active && in_array($user->role, [StaffRole::SuperAdmin, StaffRole::Admin], true));
        Gate::define('view-system-history', function (User $user): bool {
            if (! $user->is_active) {
                return false;
            }
            if (in_array($user->role, [StaffRole::SuperAdmin, StaffRole::Admin], true)) {
                return true;
            }
            if ($user->role === StaffRole::DepartmentStaff) {
                return $user->department_id !== null;
            }

            $department = Department::customerRelations();

            return $user->role === StaffRole::Cr && $department !== null
                && (int) $user->department_id === (int) $department->id;
        });
        Gate::define('access-staff-submission', fn (User $user): bool => true);
        Gate::define('access-department', function (User $user, Department|int $department): bool {
            if (! $user->hasRole(StaffRole::DepartmentStaff)) {
                return true;
            }

            $departmentId = $department instanceof Department ? $department->getKey() : $department;

            return $user->department_id === $departmentId;
        });
    }
}
