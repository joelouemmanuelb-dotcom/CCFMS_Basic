<?php

namespace App\Services;

use App\Enums\ResolutionReportState;
use App\Enums\TicketActorType;
use App\Enums\TicketEventType;
use App\Models\ResolutionReport;
use App\Models\ResolutionReportEvidence;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class TicketResolutionReportService
{
    public function __construct(
        private TicketAuthorization $authorization,
        private TicketActivityRecorder $activityRecorder,
    ) {}

    public function submit(User $submitter, Ticket $ticket, string $reportContent): ResolutionReport
    {
        $reportContent = trim($reportContent);
        $characterCount = mb_strlen($reportContent);
        if ($reportContent === '' || $characterCount > (int) config('ticket-evidence.max_report_characters', 30_000)) {
            throw ValidationException::withMessages(['report_content' => 'Enter a report within the configured character limit.']);
        }

        return DB::transaction(function () use ($submitter, $ticket, $reportContent, $characterCount): ResolutionReport {
            $lockedTicket = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            $freshSubmitter = User::query()->findOrFail($submitter->id);
            if (! $this->authorization->canSubmitResolutionReport($freshSubmitter, $lockedTicket)) {
                abort(404);
            }

            $versionNumber = (int) ResolutionReport::query()
                ->where('ticket_id', $lockedTicket->id)
                ->max('version_number') + 1;
            $report = new ResolutionReport;
            $report->forceFill([
                'ticket_id' => $lockedTicket->id,
                'version_number' => $versionNumber,
                'submitted_by_user_id' => $freshSubmitter->id,
                'report_content' => $reportContent,
                'state' => ResolutionReportState::Submitted,
                'character_count' => $characterCount,
                'submitted_at' => now('UTC'),
            ])->save();

            $this->activityRecorder->record(
                $lockedTicket,
                $versionNumber === 1 ? TicketEventType::ResolutionReportSubmitted : TicketEventType::ResolutionReportRevised,
                TicketActorType::Staff,
                $freshSubmitter,
                [
                    'resolution_report_id' => (int) $report->id,
                    'version_number' => $versionNumber,
                    'state' => ResolutionReportState::Submitted->value,
                    'character_count' => $characterCount,
                ],
            );

            return $report;
        });
    }

    public function uploadEvidence(User $uploader, ResolutionReport $report, UploadedFile $file): ResolutionReportEvidence
    {
        $fileMetadata = $this->validatedFileMetadata($file);
        $disk = Storage::disk((string) config('ticket-evidence.disk', 'ticket_evidence'));
        $storedPath = null;

        try {
            return DB::transaction(function () use ($uploader, $report, $file, $fileMetadata, $disk, &$storedPath): ResolutionReportEvidence {
                $lockedReport = ResolutionReport::query()->lockForUpdate()->findOrFail($report->id);
                $ticket = Ticket::query()->lockForUpdate()->findOrFail($lockedReport->ticket_id);
                $freshUploader = User::query()->findOrFail($uploader->id);
                if (! $this->authorization->canManageResolutionReports($freshUploader, $ticket)) {
                    abort(404);
                }

                $directory = 'ticket-evidence/'.$ticket->id.'/'.$lockedReport->id;
                $filename = Str::uuid().'.'.$fileMetadata['extension'];
                $storedPath = $directory.'/'.$filename;
                if ($disk->putFileAs($directory, $file, $filename, ['visibility' => 'private']) === false) {
                    throw new RuntimeException('Private evidence storage failed.');
                }
                $checksum = hash_file('sha256', $file->getRealPath());
                if ($checksum === false) {
                    throw new RuntimeException('Evidence checksum could not be calculated.');
                }

                $evidence = new ResolutionReportEvidence;
                $evidence->forceFill([
                    'resolution_report_id' => $lockedReport->id,
                    'uploader_user_id' => $freshUploader->id,
                    'storage_path' => $storedPath,
                    'checksum_sha256' => $checksum,
                    'mime_type' => $fileMetadata['mime_type'],
                    'file_extension' => $fileMetadata['extension'],
                    'byte_size' => $fileMetadata['byte_size'],
                    'uploaded_at' => now('UTC'),
                ])->save();

                $this->activityRecorder->record(
                    $ticket,
                    TicketEventType::ResolutionEvidenceUploaded,
                    TicketActorType::Staff,
                    $freshUploader,
                    [
                        'resolution_report_id' => (int) $lockedReport->id,
                        'version_number' => (int) $lockedReport->version_number,
                        'evidence_id' => (int) $evidence->id,
                        'mime_type' => $fileMetadata['mime_type'],
                        'file_extension' => $fileMetadata['extension'],
                        'byte_size' => $fileMetadata['byte_size'],
                    ],
                );

                return $evidence;
            });
        } catch (Throwable $exception) {
            if ($storedPath !== null) {
                $disk->delete($storedPath);
            }

            throw $exception;
        }
    }

    /**
     * @return array{extension: string, mime_type: string, byte_size: int}
     */
    private function validatedFileMetadata(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $extensionMimeTypes = [
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
        ];
        $byteSize = (int) $file->getSize();
        $maximumBytes = (int) config('ticket-evidence.max_file_kilobytes', 10_240) * 1024;
        $realPath = $file->getRealPath();

        if (! $file->isValid() || $realPath === false || ! isset($extensionMimeTypes[$extension])
            || ! in_array($extension, config('ticket-evidence.allowed_extensions', []), true)
            || $byteSize < 1 || $byteSize > $maximumBytes) {
            throw ValidationException::withMessages(['evidence' => 'Choose a valid PDF, PNG, or JPEG file within the configured size limit.']);
        }

        $fileInfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeType = $fileInfo->file($realPath);
        if ($mimeType !== $extensionMimeTypes[$extension]) {
            throw ValidationException::withMessages(['evidence' => 'The file extension does not match its actual content type.']);
        }

        if ($extension === 'pdf' && ! str_starts_with((string) file_get_contents($realPath, false, null, 0, 5), '%PDF-')) {
            throw ValidationException::withMessages(['evidence' => 'The uploaded file does not contain a valid PDF header.']);
        }

        if (in_array($extension, ['png', 'jpg', 'jpeg'], true)) {
            $image = @getimagesize($realPath);
            if ($image === false || ($image['mime'] ?? null) !== $extensionMimeTypes[$extension]) {
                throw ValidationException::withMessages(['evidence' => 'The uploaded image content could not be validated.']);
            }
        }

        return ['extension' => $extension, 'mime_type' => $mimeType, 'byte_size' => $byteSize];
    }
}
