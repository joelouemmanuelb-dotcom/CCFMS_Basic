<?php

namespace Database\Factories;

use App\Enums\ResolutionReportState;
use App\Models\ResolutionReport;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResolutionReport>
 */
class ResolutionReportFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $content = 'The reported issue was corrected and confirmed.';

        return [
            'ticket_id' => Ticket::factory(),
            'version_number' => 1,
            'submitted_by_user_id' => User::factory(),
            'report_content' => $content,
            'state' => ResolutionReportState::Submitted,
            'character_count' => mb_strlen($content),
            'submitted_at' => now('UTC'),
        ];
    }
}
