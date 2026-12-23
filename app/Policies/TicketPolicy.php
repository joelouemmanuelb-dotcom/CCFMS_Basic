<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Enums\TicketCrPermission;
use App\Enums\TicketPermissionScope;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketAuthorization;

class TicketPolicy
{
    public function __construct(private TicketAuthorization $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->canViewQueue($user);
    }

    public function view(User $user, Ticket $ticket): bool
    {
        return $this->authorization->canView($user, $ticket);
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreateIntake($user);
    }

    public function manageAccessLinks(User $user): bool
    {
        return $this->authorization->canUseCrScope($user, TicketPermissionScope::AccessLinksManage);
    }

    public function manageInvalidSubmissions(User $user): bool
    {
        return $this->authorization->canUseCrScope($user, TicketPermissionScope::InvalidSubmissionsManage);
    }

    public function manageRelationships(User $user): bool
    {
        return $this->authorization->canUseCrScope($user, TicketPermissionScope::RelationshipsManage);
    }

    public function manageCrGrants(User $user, Ticket $ticket): bool
    {
        return $this->authorization->canAdministerCrGrants($user, $ticket);
    }

    public function lifecycle(User $user, Ticket $ticket): bool
    {
        return $this->authorization->canChangeTicket($user, $ticket, TicketCrPermission::Lifecycle);
    }

    public function assignment(User $user, Ticket $ticket): bool
    {
        return $this->authorization->canChangeTicket($user, $ticket, TicketCrPermission::Assignment);
    }

    public function followUp(User $user, Ticket $ticket): bool
    {
        return $this->authorization->canView($user, $ticket) && ($user->role !== StaffRole::Cr || $this->authorization->canPerformCrAction($user, $ticket, TicketCrPermission::FollowUp));
    }

    public function priority(User $user, Ticket $ticket): bool
    {
        return $this->authorization->canChangeTicket($user, $ticket, TicketCrPermission::Priority);
    }

    public function viewResolutionReports(User $user, Ticket $ticket): bool
    {
        return $this->authorization->canViewResolutionReports($user, $ticket);
    }

    public function manageResolutionReports(User $user, Ticket $ticket): bool
    {
        return $this->authorization->canManageResolutionReports($user, $ticket);
    }

    public function submitResolutionReport(User $user, Ticket $ticket): bool
    {
        return $this->authorization->canSubmitResolutionReport($user, $ticket);
    }

    public function verifyResolution(User $user, Ticket $ticket): bool
    {
        return $this->authorization->canVerifyResolution($user, $ticket);
    }

    public function viewAnyResolutionVerifications(User $user): bool
    {
        return $this->authorization->canAccessResolutionVerificationWorkspace($user);
    }
}
