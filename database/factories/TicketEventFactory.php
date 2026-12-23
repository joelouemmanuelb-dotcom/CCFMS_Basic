<?php

namespace Database\Factories;

use App\Enums\TicketActorType;
use App\Enums\TicketEventType;
use App\Models\Department;
use App\Models\TicketEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TicketEvent>
 */
class TicketEventFactory extends Factory
{
    protected $model = TicketEvent::class;

    public function definition(): array
    {
        return [
            'ticket_id' => TicketFactory::new(),
            'event_type' => TicketEventType::CustomerSubmitted,
            'actor_type' => TicketActorType::Customer,
            'department_id' => Department::customerRelations()?->id,
            'occurred_at' => now('UTC'),
            'safe_details' => [],
            'created_at' => now('UTC'),
        ];
    }
}
