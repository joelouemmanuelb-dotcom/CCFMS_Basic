<?php

namespace App\Http\Controllers;

use App\Enums\ResolutionDecision;
use App\Enums\TicketEventType;
use App\Models\ResolutionReport;
use App\Models\ResolutionReportEvidence;
use App\Models\Ticket;
use App\Services\TicketAuthorization;
use App\Services\TicketResolutionReportService;
use App\Services\TicketResolutionVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketResolutionReportController extends Controller
{
    public function index(Request $request, Ticket $ticket): Response
    {
        abort_unless($request->user()->can('viewResolutionReports', $ticket), 404);
        $reports = $ticket->resolutionReports()->with('submitter:id,name')->get();

        return response()->view('tickets.resolution-reports.index', [
            'ticket' => $ticket,
            'reports' => $reports,
            'canSubmitReports' => $request->user()->can('submitResolutionReport', $ticket),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function create(Request $request, Ticket $ticket): Response
    {
        abort_unless($request->user()->can('submitResolutionReport', $ticket), 404);

        return response()->view('tickets.resolution-reports.create', ['ticket' => $ticket])
            ->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, Ticket $ticket, TicketResolutionReportService $service): RedirectResponse
    {
        abort_unless($request->user()->can('submitResolutionReport', $ticket), 404);
        $data = $request->validate([
            'report_content' => ['required', 'string', 'max:'.(int) config('ticket-evidence.max_report_characters', 30_000)],
        ]);
        $report = $service->submit($request->user(), $ticket, $data['report_content']);

        return redirect()->route('tickets.resolution-reports.show', [$ticket, $report])->with('status', 'Resolution report revision submitted.');
    }

    public function show(Request $request, Ticket $ticket, ResolutionReport $resolutionReport): Response
    {
        abort_unless((int) $resolutionReport->ticket_id === (int) $ticket->id, 404);
        abort_unless($request->user()->can('viewResolutionReports', $ticket), 404);
        $resolutionReport->load(['submitter:id,name', 'evidence.uploader:id,name']);
        $verificationHistory = $resolutionReport->verifications()->with('verifier:id,name')->get();
        $latestDecision = $verificationHistory->last();
        $currentReport = $ticket->resolutionReports()->first();
        $isCurrentReport = $currentReport !== null && (int) $currentReport->id === (int) $resolutionReport->id;
        $wasReopenedAfterDecision = $latestDecision !== null
            && (int) $latestDecision->reopened_event_count < $ticket->events()
                ->where('event_type', TicketEventType::TicketReopened->value)
                ->count();

        return response()->view('tickets.resolution-reports.show', [
            'ticket' => $ticket,
            'report' => $resolutionReport,
            'canSubmitReports' => $request->user()->can('submitResolutionReport', $ticket),
            'canManageReports' => $request->user()->can('manageResolutionReports', $ticket),
            'canVerifyResolution' => $isCurrentReport && $request->user()->can('verifyResolution', $ticket),
            'latestVersion' => (int) $ticket->resolutionReports()->max('version_number'),
            'verificationHistory' => $verificationHistory,
            'latestDecision' => $latestDecision,
            'expectedLatestDecisionId' => $latestDecision?->id,
            'isCurrentReport' => $isCurrentReport,
            'verificationIsStale' => $wasReopenedAfterDecision,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function uploadEvidence(Request $request, Ticket $ticket, ResolutionReport $resolutionReport, TicketResolutionReportService $service): RedirectResponse
    {
        abort_unless((int) $resolutionReport->ticket_id === (int) $ticket->id, 404);
        abort_unless($request->user()->can('manageResolutionReports', $ticket), 404);
        $extensions = config('ticket-evidence.allowed_extensions', ['pdf', 'png', 'jpg', 'jpeg']);
        $data = $request->validate([
            'evidence' => [
                'required',
                'file',
                'max:'.(int) config('ticket-evidence.max_file_kilobytes', 10_240),
                'extensions:'.implode(',', $extensions),
                'mimes:'.implode(',', $extensions),
            ],
        ]);
        $service->uploadEvidence($request->user(), $resolutionReport, $data['evidence']);

        return redirect()->route('tickets.resolution-reports.show', [$ticket, $resolutionReport])->with('status', 'Private evidence uploaded.');
    }

    public function downloadEvidence(Request $request, Ticket $ticket, ResolutionReport $resolutionReport, ResolutionReportEvidence $evidence): StreamedResponse
    {
        abort_unless((int) $resolutionReport->ticket_id === (int) $ticket->id
            && (int) $evidence->resolution_report_id === (int) $resolutionReport->id, 404);
        abort_unless($request->user()->can('viewResolutionReports', $ticket), 404);
        $evidence->setRelation('report', $resolutionReport);
        abort_unless($evidence->hasSafePrivatePath(), 404);
        $expectedMimeTypes = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg'];
        abort_unless(($expectedMimeTypes[$evidence->file_extension] ?? null) === $evidence->mime_type, 404);

        $disk = Storage::disk((string) config('ticket-evidence.disk', 'ticket_evidence'));
        abort_unless($disk->exists($evidence->storage_path), 404);
        $stream = $disk->readStream($evidence->storage_path);
        abort_if($stream === false, 404);

        return response()->streamDownload(
            function () use ($stream): void {
                fpassthru($stream);
                fclose($stream);
            },
            'evidence-'.$evidence->id.'.'.$evidence->file_extension,
            [
                'Content-Type' => $evidence->mime_type,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-store, private',
                'Referrer-Policy' => 'no-referrer',
            ],
        );
    }

    public function verificationQueue(Request $request, TicketAuthorization $authorization): Response
    {
        abort_unless($request->user()->can('viewAnyResolutionVerifications', Ticket::class), 404);
        $reports = $authorization->visibleResolutionVerificationReportsQuery($request->user())
            ->with(['ticket:id,public_reference,status,assigned_department_id', 'submitter:id,name'])
            ->orderByDesc('submitted_at')
            ->paginate(25);

        return response()->view('tickets.resolution-verifications.index', ['reports' => $reports])
            ->header('Cache-Control', 'no-store, private');
    }

    public function decideVerification(
        Request $request,
        Ticket $ticket,
        ResolutionReport $resolutionReport,
        TicketResolutionVerificationService $service,
    ): RedirectResponse {
        abort_unless((int) $resolutionReport->ticket_id === (int) $ticket->id, 404);
        abort_unless($request->user()->can('verifyResolution', $ticket), 404);
        $data = $request->validate([
            'decision' => ['required', 'in:verified,changes_requested,rejected'],
            'decision_reason' => ['nullable', 'string', 'max:5000'],
            'expected_latest_decision_id' => ['nullable', 'integer', 'min:1'],
            'confirmation' => ['accepted'],
        ]);
        $service->decide(
            $request->user(),
            $ticket,
            $resolutionReport,
            ResolutionDecision::from($data['decision']),
            $data['decision_reason'] ?? null,
            isset($data['expected_latest_decision_id']) ? (int) $data['expected_latest_decision_id'] : null,
        );

        return redirect()->route('tickets.resolution-reports.show', [$ticket, $resolutionReport])
            ->with('status', 'Resolution verification decision recorded.');
    }
}
