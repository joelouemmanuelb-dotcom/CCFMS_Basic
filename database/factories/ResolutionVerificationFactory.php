<?php

namespace Database\Factories;

use App\Enums\ResolutionDecision;
use App\Models\ResolutionReport;
use App\Models\ResolutionVerification;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResolutionVerification>
 */
class ResolutionVerificationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'resolution_report_id' => ResolutionReport::factory(),
            'report_version_number' => 1,
            'decision_sequence' => 1,
            'reopened_event_count' => 0,
            'verifier_user_id' => User::factory(),
            'decision' => ResolutionDecision::Verified,
            'decision_reason' => null,
            'decided_at' => now('UTC'),
        ];
    }
}
