<?php

namespace Database\Factories;

use App\Models\ResolutionReport;
use App\Models\ResolutionReportEvidence;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ResolutionReportEvidence>
 */
class ResolutionReportEvidenceFactory extends Factory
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
            'uploader_user_id' => fn (array $attributes): int => ResolutionReport::query()->findOrFail($attributes['resolution_report_id'])->submitted_by_user_id,
            'storage_path' => function (array $attributes): string {
                $report = ResolutionReport::query()->findOrFail($attributes['resolution_report_id']);

                return 'ticket-evidence/'.$report->ticket_id.'/'.$report->id.'/'.Str::uuid().'.pdf';
            },
            'checksum_sha256' => hash('sha256', 'factory evidence'),
            'mime_type' => 'application/pdf',
            'file_extension' => 'pdf',
            'byte_size' => 16,
            'uploaded_at' => now('UTC'),
        ];
    }
}
