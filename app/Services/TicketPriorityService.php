<?php

namespace App\Services;

use App\Enums\TicketActorType;
use App\Enums\TicketCrPermission;
use App\Enums\TicketEventType;
use App\Enums\TicketPriority;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class TicketPriorityService
{
    public function __construct(private TicketAuthorization $authorization, private TicketActivityRecorder $events) {}

    public function change(User $actor, Ticket $ticket, TicketPriority $priority): Ticket
    {
        return DB::transaction(function () use ($actor, $ticket, $priority): Ticket {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            if (! $this->authorization->canChangeTicket($actor, $locked, TicketCrPermission::Priority)) {
                throw new AuthorizationException;
            }
            $previous = $locked->priority;
            if ($previous !== $priority) {
                $locked->forceFill(['priority' => $priority])->save();
                $this->events->record($locked, TicketEventType::PriorityChanged, TicketActorType::Staff, $actor, ['previous_priority' => $previous->value, 'new_priority' => $priority->value]);
            }

            return $locked->refresh();
        });
    }
}
