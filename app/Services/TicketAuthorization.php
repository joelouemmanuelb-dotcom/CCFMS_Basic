<?php

namespace App\Services;

use App\Enums\StaffRole;
use App\Enums\TicketCrPermission;
use App\Enums\TicketEventType;
use App\Enums\TicketPermissionScope;
use App\Models\CustomerRelationsPermissionGrant;
use App\Models\Department;
use App\Models\ResolutionReport;
use App\Models\Ticket;
use App\Models\TicketCrPermissionGrant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

class TicketAuthorization
{
    public function canViewQueue(User $user): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($this->isOrganizationTicketAdministrator($user)) {
            return true;
        }

        if ($this->isCustomerRelationsMember($user)) {
            return $this->hasCrPermission($user, TicketPermissionScope::ReviewQueue);
        }

        return $user->role === StaffRole::DepartmentStaff && $user->department_id !== null;
    }

    public function canView(User $user, Ticket $ticket): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($this->isOrganizationTicketAdministrator($user)) {
            return true;
        }

        if ($this->isCustomerRelationsMember($user)) {
            return $this->hasCrPermission($user, TicketPermissionScope::ReviewQueue)
                && $this->canPerformCrAction($user, $ticket, TicketCrPermission::Review);
        }

        if ($user->role !== StaffRole::DepartmentStaff || $user->department_id === null) {
            return false;
        }

        return $ticket->assigned_department_id !== null
            && (int) $ticket->assigned_department_id === (int) $user->department_id;
    }

    public function canCreateIntake(User $user): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($this->isOrganizationTicketAdministrator($user)) {
            return true;
        }

        if ($user->role === StaffRole::DepartmentStaff && ! $this->isCustomerRelationsMember($user)) {
            return $user->department_id !== null;
        }

        return $this->hasCrPermission($user, TicketPermissionScope::IntakeCreate);
    }

    public function canUseCrScope(User $user, TicketPermissionScope $scope): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($this->isOrganizationTicketAdministrator($user)) {
            return true;
        }

        return $this->hasCrPermission($user, $scope);
    }

    public function hasCrPermission(User $user, TicketPermissionScope $scope): bool
    {
        if (! $user->is_active || ! $this->isCustomerRelationsMember($user)
            || ! Schema::hasTable('customer_relations_permission_grants')) {
            return false;
        }

        $department = Department::customerRelations();
        if ($department === null || ! $department->is_active) {
            return false;
        }

        return CustomerRelationsPermissionGrant::query()
            ->where('user_id', $user->id)
            ->where('department_id', $department->id)
            ->where('scope', $scope->value)
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now('UTC')))
            ->exists();
    }

    public function canViewOrganizationTicketHistory(User $user): bool
    {
        return $this->hasCrPermission($user, TicketPermissionScope::ReviewQueue);
    }

    public function canManageAccessLinks(User $user): bool
    {
        return $this->canUseCrScope($user, TicketPermissionScope::AccessLinksManage);
    }

    public function canPerformCrAction(User $user, Ticket $ticket, TicketCrPermission $permission): bool
    {
        if (! $user->is_active || ! $this->isEligibleCrRecipient($user)
            || ! Schema::hasTable('ticket_cr_permission_grants')) {
            return false;
        }

        return TicketCrPermissionGrant::query()
            ->where('ticket_id', $ticket->id)
            ->where('recipient_user_id', $user->id)
            ->where('permission', $permission->value)
            ->whereNull('revoked_at')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now('UTC')))
            ->exists();
    }

    public function visibleTicketsQuery(User $user): Builder
    {
        $query = Ticket::query();
        if (! $user->is_active) {
            return $query->whereRaw('1 = 0');
        }
        if ($this->isOrganizationTicketAdministrator($user)) {
            return $query;
        }
        if ($this->isCustomerRelationsMember($user)) {
            if (! $this->hasCrPermission($user, TicketPermissionScope::ReviewQueue)
                || ! Schema::hasTable('ticket_cr_permission_grants')) {
                return $query->whereRaw('1 = 0');
            }

            return $query->whereIn('tickets.id', TicketCrPermissionGrant::query()
                ->select('ticket_id')->where('recipient_user_id', $user->id)
                ->where('permission', TicketCrPermission::Review->value)->whereNull('revoked_at')
                ->where(fn ($grant) => $grant->whereNull('expires_at')->orWhere('expires_at', '>', now('UTC'))));
        }
        if ($user->role !== StaffRole::DepartmentStaff || $user->department_id === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('assigned_department_id', $user->department_id);
    }

    public function canAdministerCrGrants(User $actor, Ticket $ticket): bool
    {
        if (! $actor->is_active) {
            return false;
        }
        if ($actor->role === StaffRole::SuperAdmin) {
            return true;
        }

        return $actor->role === StaffRole::Admin && $actor->department_id !== null
            && $ticket->assigned_department_id !== null
            && (int) $ticket->assigned_department_id === (int) $actor->department_id;
    }

    public function isEligibleCrRecipient(User $user): bool
    {
        $department = Department::customerRelations();

        return $user->is_active && $department !== null && $department->is_active
            && $user->role === StaffRole::Cr && (int) $user->department_id === (int) $department->id;
    }

    public function canChangeTicket(User $user, Ticket $ticket, TicketCrPermission $permission): bool
    {
        if (! $user->is_active) {
            return false;
        }
        if ($user->role === StaffRole::Admin || $user->role === StaffRole::SuperAdmin) {
            return true;
        }
        if ($this->isCustomerRelationsMember($user)) {
            return $this->canPerformCrAction($user, $ticket, $permission);
        }
        if ($user->role === StaffRole::DepartmentStaff) {
            return $user->department_id !== null && $ticket->assigned_department_id !== null
                && (int) $user->department_id === (int) $ticket->assigned_department_id;
        }

        return $this->canPerformCrAction($user, $ticket, $permission);
    }

    public function canTransferDepartment(User $user, Ticket $ticket): bool
    {
        if (! $user->is_active || $this->isCustomerRelationsMember($user)) {
            return false;
        }
        if (in_array($user->role, [StaffRole::Admin, StaffRole::SuperAdmin], true)) {
            return true;
        }

        return $user->role === StaffRole::DepartmentStaff && $user->department_id !== null
            && (int) $user->department_id === (int) $ticket->assigned_department_id;
    }

    public function isCustomerRelationsMember(User $user): bool
    {
        $department = Department::customerRelations();

        return $department !== null
            && in_array($user->role, [StaffRole::Cr, StaffRole::DepartmentStaff], true)
            && (int) $user->department_id === (int) $department->id;
    }

    public function canViewResolutionReports(User $user, Ticket $ticket): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if (in_array($user->role, [StaffRole::Admin, StaffRole::SuperAdmin], true)) {
            return $this->canView($user, $ticket);
        }

        if ($user->role === StaffRole::DepartmentStaff) {
            return ! $this->isCustomerRelationsMember($user) && $this->canView($user, $ticket);
        }

        return $user->role === StaffRole::Cr
            && $this->canPerformCrAction($user, $ticket, TicketCrPermission::Review)
            && ($this->hasCrOperationalScope($user, 'resolution_reports')
                || $this->hasCrOperationalScope($user, 'completion_reviews'));
    }

    public function canManageResolutionReports(User $user, Ticket $ticket): bool
    {
        if (! $user->is_active || ! $this->canView($user, $ticket)) {
            return false;
        }

        return in_array($user->role, [StaffRole::Admin, StaffRole::SuperAdmin], true)
            || ($user->role === StaffRole::DepartmentStaff && ! $this->isCustomerRelationsMember($user));
    }

    public function canSubmitResolutionReport(User $user, Ticket $ticket): bool
    {
        return $user->is_active
            && $user->role === StaffRole::DepartmentStaff
            && ! $this->isCustomerRelationsMember($user)
            && $this->canView($user, $ticket);
    }

    public function canAccessResolutionVerificationWorkspace(User $user): bool
    {
        return $this->isEligibleCrRecipient($user)
            && $this->hasCrOperationalScope($user, 'completion_reviews');
    }

    public function canVerifyResolution(User $user, Ticket $ticket): bool
    {
        return $this->canAccessResolutionVerificationWorkspace($user)
            && $this->canPerformCrAction($user, $ticket, TicketCrPermission::Review)
            && $this->canPerformCrAction($user, $ticket, TicketCrPermission::ResolutionVerify);
    }

    public function visibleResolutionVerificationReportsQuery(User $user): Builder
    {
        $query = ResolutionReport::query()->select([
            'id',
            'ticket_id',
            'version_number',
            'submitted_by_user_id',
            'state',
            'character_count',
            'submitted_at',
        ])->with([
            'ticket.assignedDepartment:id,name',
            'ticket.events' => fn ($eventQuery) => $eventQuery->select(['id', 'ticket_id', 'event_type'])
                ->where('event_type', TicketEventType::TicketReopened->value),
            'verifications' => fn ($verificationQuery) => $verificationQuery->select([
                'id',
                'resolution_report_id',
                'report_version_number',
                'decision_sequence',
                'verifier_user_id',
                'decision',
                'reopened_event_count',
                'decided_at',
            ]),
        ]);
        if (! $this->canAccessResolutionVerificationWorkspace($user)
            || ! Schema::hasTable('ticket_cr_permission_grants')) {
            return $query->whereRaw('1 = 0');
        }

        $reviewGrantTickets = TicketCrPermissionGrant::query()
            ->select('ticket_id')->where('recipient_user_id', $user->id)
            ->where('permission', TicketCrPermission::Review->value)->whereNull('revoked_at')
            ->where(fn ($grant) => $grant->whereNull('expires_at')->orWhere('expires_at', '>', now('UTC')));
        $verificationGrantTickets = TicketCrPermissionGrant::query()
            ->select('ticket_id')->where('recipient_user_id', $user->id)
            ->where('permission', TicketCrPermission::ResolutionVerify->value)->whereNull('revoked_at')
            ->where(fn ($grant) => $grant->whereNull('expires_at')->orWhere('expires_at', '>', now('UTC')));

        return $query->whereIn('ticket_id', $reviewGrantTickets)
            ->whereIn('ticket_id', $verificationGrantTickets)
            ->whereRaw('version_number = (SELECT MAX(latest.version_number) FROM resolution_reports AS latest WHERE latest.ticket_id = resolution_reports.ticket_id)');
    }

    private function isOrganizationTicketAdministrator(User $user): bool
    {
        return in_array($user->role, [StaffRole::Admin, StaffRole::SuperAdmin], true);
    }

    private function hasCrOperationalScope(User $user, string $scope): bool
    {
        $department = Department::customerRelations();
        if (! $user->is_active || $user->role !== StaffRole::Cr
            || $department === null || ! $department->is_active
            || (int) $user->department_id !== (int) $department->id
            || ! Schema::hasTable('customer_relations_permission_grants')) {
            return false;
        }

        return CustomerRelationsPermissionGrant::query()
            ->where('user_id', $user->id)
            ->where('department_id', $department->id)
            ->where('scope', $scope)
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->where(fn ($grant) => $grant->whereNull('expires_at')->orWhere('expires_at', '>', now('UTC')))
            ->exists();
    }
}
