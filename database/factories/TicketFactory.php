<?php

namespace Database\Factories;

use App\Enums\TicketCategory;
use App\Enums\TicketIntakeSource;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Department;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    protected $model = Ticket::class;

    public function definition(): array
    {
        $department = Department::customerRelations() ?? Department::query()->firstOrFail();

        return [
            'public_reference' => Ticket::generatePublicReference(),
            'category' => fake()->randomElement(TicketCategory::cases()),
            'priority' => TicketPriority::Normal,
            'intake_source' => TicketIntakeSource::CustomerSubmitted,
            'status' => TicketStatus::Submitted,
            'customer_name' => fake()->name(),
            'subject' => fake()->sentence(5),
            'customer_email' => fake()->safeEmail(),
            'customer_phone' => fake()->phoneNumber(),
            'customer_description' => fake()->paragraph(),
            'submitted_at' => now('UTC'),
            'customer_selected_department_id' => $department->id,
            'customer_selected_department_name' => $department->name,
            'customer_selected_department_code' => $department->code,
        ];
    }

    public function staffEncodedBy(int $userId): static
    {
        return $this->state(fn (): array => [
            'intake_source' => TicketIntakeSource::StaffEncoded,
            'encoded_by_user_id' => $userId,
            'encoded_by_snapshot' => $userId === null ? null : ['id' => $userId, 'name' => 'Encoded Staff', 'role' => 'department_staff'],
        ]);
    }
}
