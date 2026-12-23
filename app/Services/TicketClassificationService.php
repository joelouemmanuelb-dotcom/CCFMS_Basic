<?php

namespace App\Services;

use App\Enums\StaffRole;
use App\Enums\TicketActorType;
use App\Enums\TicketEventType;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketClassificationService
{
    public function __construct(private TicketAuthorization $authorization, private TicketActivityRecorder $activity, private TicketRoutingService $routing) {}

    public function update(User $actor, Ticket $ticket, string $category, ?string $subcategory): Ticket
    {
        return DB::transaction(function () use ($actor, $ticket, $category, $subcategory): Ticket {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            if (! $this->authorization->canView($actor, $locked) || ! in_array($actor->role, [StaffRole::Admin, StaffRole::SuperAdmin, StaffRole::DepartmentStaff], true)) {
                throw new AuthorizationException;
            }
            if (in_array($locked->status, [TicketStatus::Resolved, TicketStatus::Closed], true)) {
                throw ValidationException::withMessages(['category' => 'Completed tickets cannot be reclassified.']);
            }
            $oldRoutingContext = $this->routing->routingContext($locked);
            $previousCategory = $locked->category->value;
            $previousSubcategory = $locked->subcategory;
            $locked->forceFill(['category' => $category, 'subcategory' => $subcategory])->save();
            $this->activity->record($locked, TicketEventType::ClassificationChanged, TicketActorType::Staff, $actor, ['previous_category' => $previousCategory, 'new_category' => $category, 'previous_subcategory' => $previousSubcategory, 'new_subcategory' => $subcategory]);
            $this->routing->detect($locked->refresh(), $oldRoutingContext, $actor, 'classification_changed', 'Ticket category or subcategory changed.');

            return $locked->refresh();
        });
    }
}
