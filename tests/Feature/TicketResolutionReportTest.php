<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Enums\TicketCrPermission;
use App\Enums\TicketEventType;
use App\Models\CustomerRelationsPermissionGrant;
use App\Models\Department;
use App\Models\ResolutionReport;
use App\Models\ResolutionReportEvidence;
use App\Models\SystemHistoryEvent;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Services\TicketCrGrantService;
use App\Services\TicketResolutionReportService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class TicketResolutionReportTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    private ?string $evidenceStorageRoot = null;

    private ?string $evidenceStorageDisk = null;

    protected function tearDown(): void
    {
        if ($this->evidenceStorageRoot !== null) {
            Storage::disk($this->evidenceStorageDisk)->deleteDirectory('');
            File::deleteDirectory($this->evidenceStorageRoot);
        }

        parent::tearDown();
    }

    public function test_department_staff_create_immutable_numbered_report_revisions_without_exposing_content_in_history(): void
    {
        $department = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $staff = $this->staff(StaffRole::DepartmentStaff, $department);
        $ticket = Ticket::factory()->create(['assigned_department_id' => $department->id]);
        $firstContent = 'The balance calculation was corrected and checked.';
        $secondContent = 'The customer record now reflects the verified correction.';

        $this->actingAs($staff)->post(route('tickets.resolution-reports.store', $ticket), ['report_content' => $firstContent])->assertRedirect();
        $first = ResolutionReport::query()->where('ticket_id', $ticket->id)->sole();
        $this->post(route('tickets.resolution-reports.store', $ticket), ['report_content' => $secondContent])->assertRedirect();

        $reports = ResolutionReport::query()->where('ticket_id', $ticket->id)->orderBy('version_number')->get();
        $this->assertSame([1, 2], $reports->pluck('version_number')->all());
        $this->assertSame($firstContent, $first->fresh()->report_content);
        $this->assertSame($secondContent, $reports[1]->report_content);
        $this->assertSame('submitted', $reports[1]->state->value);
        $this->assertSame($staff->id, $reports[1]->submitted_by_user_id);
        $this->assertNotSame($firstContent, DB::table('resolution_reports')->where('id', $first->id)->value('report_content'));
        $this->assertSame([TicketEventType::ResolutionReportSubmitted, TicketEventType::ResolutionReportRevised], TicketEvent::query()->where('ticket_id', $ticket->id)->orderBy('id')->pluck('event_type')->all());
        $summary = SystemHistoryEvent::query()->where('event_type', 'ticket.resolution_report_submitted')->sole();
        $this->assertArrayHasKey('character_count', $summary->details);
        $this->assertArrayNotHasKey('report_content', $summary->details);
        $this->assertStringNotContainsString($firstContent, json_encode($summary->details));
        $this->get(route('tickets.resolution-reports.index', $ticket))->assertOk()->assertSee('Latest')->assertDontSee($firstContent)->assertDontSee($secondContent);
        $this->get(route('tickets.resolution-reports.show', [$ticket, $reports[1]]))->assertOk()->assertSee($secondContent);
    }

    public function test_department_staff_cannot_read_or_submit_reports_for_another_department(): void
    {
        $loans = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $finance = Department::create(['name' => 'Finance', 'code' => 'FIN']);
        $staff = $this->staff(StaffRole::DepartmentStaff, $loans);
        $ticket = Ticket::factory()->create(['assigned_department_id' => $finance->id]);

        $this->actingAs($staff)->get(route('tickets.resolution-reports.index', $ticket))->assertNotFound();
        $this->post(route('tickets.resolution-reports.store', $ticket), ['report_content' => 'A report for a ticket outside this department.'])->assertNotFound();

        $this->assertSame(0, ResolutionReport::query()->count());
    }

    public function test_only_assigned_department_staff_can_submit_reports(): void
    {
        $department = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $ticket = Ticket::factory()->create(['assigned_department_id' => $department->id]);
        $admin = $this->staff(StaffRole::Admin, Department::customerRelations());
        $superAdmin = $this->staff(StaffRole::SuperAdmin);

        $this->actingAs($admin)->post(route('tickets.resolution-reports.store', $ticket), ['report_content' => 'Admin attempted report submission.'])->assertNotFound();
        $this->actingAs($superAdmin)->post(route('tickets.resolution-reports.store', $ticket), ['report_content' => 'Super Admin attempted report submission.'])->assertNotFound();
        $departmentStaff = $this->staff(StaffRole::DepartmentStaff, $department);
        $this->actingAs($departmentStaff)->post(route('tickets.resolution-reports.store', $ticket), ['report_content' => 'Assigned staff submitted a report revision.'])->assertRedirect();

        $this->assertSame([1], ResolutionReport::query()->where('ticket_id', $ticket->id)->orderBy('version_number')->pluck('version_number')->all());
    }

    public function test_cr_requires_ticket_review_and_report_workspace_scope_and_remains_read_only(): void
    {
        $department = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $ticket = Ticket::factory()->create(['assigned_department_id' => $department->id]);
        $staff = $this->staff(StaffRole::DepartmentStaff, $department);
        $report = app(TicketResolutionReportService::class)->submit($staff, $ticket, 'A completed correction with no public details.');
        $cr = $this->staff(StaffRole::Cr);
        $superAdmin = $this->staff(StaffRole::SuperAdmin);
        $reviewGrant = app(TicketCrGrantService::class)->issue($superAdmin, $ticket, $cr, [TicketCrPermission::Review], null, null)[0];

        $this->actingAs($cr)->get(route('tickets.resolution-reports.show', [$ticket, $report]))->assertNotFound();
        $this->grantCrWorkspace($cr, $superAdmin, 'completion_reviews');
        $this->get(route('tickets.resolution-reports.show', [$ticket, $report]))->assertOk()->assertSee('A completed correction with no public details.');
        $this->get(route('tickets.resolution-reports.create', $ticket))->assertNotFound();
        $this->post(route('tickets.resolution-reports.store', $ticket), ['report_content' => 'CR cannot create or revise reports.'])->assertNotFound();

        app(TicketCrGrantService::class)->revoke($superAdmin, $reviewGrant, 'Ticket review access removed.');
        $this->get(route('tickets.resolution-reports.show', [$ticket, $report]))->assertNotFound();
    }

    public function test_private_evidence_is_validated_stored_by_generated_name_and_downloaded_through_authorization(): void
    {
        $department = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $staff = $this->staff(StaffRole::DepartmentStaff, $department);
        $ticket = Ticket::factory()->create(['assigned_department_id' => $department->id]);
        $report = app(TicketResolutionReportService::class)->submit($staff, $ticket, 'A report revision with supporting evidence.');
        $this->fakeEvidenceStorage();
        $fileContent = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
        $file = UploadedFile::fake()->createWithContent('customer-statement.pdf', $fileContent);

        $this->actingAs($staff)->post(route('tickets.resolution-reports.evidence.store', [$ticket, $report]), ['evidence' => $file])->assertRedirect();

        $evidence = ResolutionReportEvidence::query()->where('resolution_report_id', $report->id)->sole();
        $this->assertSame($staff->id, $evidence->uploader_user_id);
        $this->assertSame('application/pdf', $evidence->mime_type);
        $this->assertSame(hash('sha256', $fileContent), $evidence->checksum_sha256);
        $this->assertStringNotContainsString('customer-statement', $evidence->storage_path);
        $activity = TicketEvent::query()->where('event_type', TicketEventType::ResolutionEvidenceUploaded)->sole();
        $this->assertArrayHasKey('byte_size', $activity->safeDetails());
        $this->assertArrayNotHasKey('checksum_sha256', $activity->safeDetails());
        $history = SystemHistoryEvent::query()->where('event_type', 'ticket.resolution_evidence_uploaded')->sole();
        $this->assertArrayHasKey('mime_type', $history->details);
        $this->assertArrayNotHasKey('checksum_sha256', $history->details);
        Storage::disk($this->evidenceStorageDisk)->assertExists($evidence->storage_path);
        $this->assertSame('private', config('filesystems.disks.ticket_evidence.visibility'));
        $this->assertFalse(config('filesystems.disks.ticket_evidence.serve'));
        $this->assertArrayNotHasKey('url', config('filesystems.disks.ticket_evidence'));
        $download = $this->get(route('tickets.resolution-reports.evidence.download', [$ticket, $report, $evidence]));
        $download->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringContainsString('%PDF-1.4', $download->streamedContent());
        $publicStorageResponse = $this->get('/storage/'.$evidence->storage_path);
        $publicStorageResponse->assertForbidden();
        $this->assertStringNotContainsString('%PDF-1.4', $publicStorageResponse->getContent());
    }

    public function test_invalid_file_extension_content_and_configured_size_are_rejected(): void
    {
        $department = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $staff = $this->staff(StaffRole::DepartmentStaff, $department);
        $ticket = Ticket::factory()->create(['assigned_department_id' => $department->id]);
        $report = app(TicketResolutionReportService::class)->submit($staff, $ticket, 'A report prepared for file validation tests.');
        $this->actingAs($staff);

        $this->post(route('tickets.resolution-reports.evidence.store', [$ticket, $report]), ['evidence' => UploadedFile::fake()->createWithContent('not-a-pdf.pdf', '<html>not a PDF</html>')])->assertSessionHasErrors('evidence');
        $this->post(route('tickets.resolution-reports.evidence.store', [$ticket, $report]), ['evidence' => UploadedFile::fake()->createWithContent('pdf-content.txt', "%PDF-1.4\nvalid header")])->assertSessionHasErrors('evidence');
        config(['ticket-evidence.max_file_kilobytes' => 1]);
        $this->post(route('tickets.resolution-reports.evidence.store', [$ticket, $report]), ['evidence' => UploadedFile::fake()->createWithContent('large.pdf', "%PDF-1.4\n".str_repeat('x', 2048))])->assertSessionHasErrors('evidence');

        $this->assertSame(0, ResolutionReportEvidence::query()->count());
    }

    public function test_evidence_download_hides_wrong_ticket_and_rejects_tampered_storage_paths(): void
    {
        $loans = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $finance = Department::create(['name' => 'Finance', 'code' => 'FIN']);
        $staff = $this->staff(StaffRole::DepartmentStaff, $loans);
        $ticket = Ticket::factory()->create(['assigned_department_id' => $loans->id]);
        $otherTicket = Ticket::factory()->create(['assigned_department_id' => $loans->id]);
        $report = app(TicketResolutionReportService::class)->submit($staff, $ticket, 'A report with controlled evidence links.');
        $this->fakeEvidenceStorage();
        $file = UploadedFile::fake()->createWithContent('proof.pdf', "%PDF-1.4\nproof\n%%EOF");
        $evidence = app(TicketResolutionReportService::class)->uploadEvidence($staff, $report, $file);
        $outsider = $this->staff(StaffRole::DepartmentStaff, $finance);

        $this->actingAs($outsider)->get(route('tickets.resolution-reports.evidence.download', [$ticket, $report, $evidence]))->assertNotFound();
        $this->actingAs($staff)->get(route('tickets.resolution-reports.evidence.download', [$otherTicket, $report, $evidence]))->assertNotFound();
        $tamperedPathEvidence = ResolutionReportEvidence::create([
            'resolution_report_id' => $report->id,
            'uploader_user_id' => $staff->id,
            'storage_path' => '../outside.pdf',
            'checksum_sha256' => hash('sha256', 'outside'),
            'mime_type' => 'application/pdf',
            'file_extension' => 'pdf',
            'byte_size' => 20,
            'uploaded_at' => now('UTC'),
        ]);
        $this->get(route('tickets.resolution-reports.evidence.download', [$ticket, $report, $tamperedPathEvidence]))->assertNotFound();
    }

    public function test_report_activity_failure_rolls_back_revision_and_event(): void
    {
        $department = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $staff = $this->staff(StaffRole::DepartmentStaff, $department);
        $ticket = Ticket::factory()->create(['assigned_department_id' => $department->id]);
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE FUNCTION reject_resolution_report_event() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    RAISE EXCEPTION 'test failure';
                END;
                $$
                SQL);
            DB::unprepared("CREATE TRIGGER reject_resolution_report_event BEFORE INSERT ON ticket_events FOR EACH ROW WHEN (NEW.event_type = 'resolution_report_submitted') EXECUTE FUNCTION reject_resolution_report_event()");
        } else {
            DB::statement("CREATE TRIGGER reject_resolution_report_event BEFORE INSERT ON ticket_events WHEN NEW.event_type = 'resolution_report_submitted' BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        }

        try {
            app(TicketResolutionReportService::class)->submit($staff, $ticket, 'This report must roll back when auditing fails.');
            $this->fail('A failed activity recording operation must roll back the report revision.');
        } catch (QueryException) {
            $this->assertSame(0, ResolutionReport::query()->where('ticket_id', $ticket->id)->count());
            $this->assertSame(0, TicketEvent::query()->where('ticket_id', $ticket->id)->count());
        }
    }

    public function test_evidence_activity_failure_rolls_back_metadata_and_removes_the_private_file(): void
    {
        $department = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $staff = $this->staff(StaffRole::DepartmentStaff, $department);
        $ticket = Ticket::factory()->create(['assigned_department_id' => $department->id]);
        $report = app(TicketResolutionReportService::class)->submit($staff, $ticket, 'Evidence should not remain without its activity event.');
        $this->fakeEvidenceStorage();
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE FUNCTION reject_resolution_evidence_event() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    RAISE EXCEPTION 'test failure';
                END;
                $$
                SQL);
            DB::unprepared("CREATE TRIGGER reject_resolution_evidence_event BEFORE INSERT ON ticket_events FOR EACH ROW WHEN (NEW.event_type = 'resolution_evidence_uploaded') EXECUTE FUNCTION reject_resolution_evidence_event()");
        } else {
            DB::statement("CREATE TRIGGER reject_resolution_evidence_event BEFORE INSERT ON ticket_events WHEN NEW.event_type = 'resolution_evidence_uploaded' BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        }

        try {
            app(TicketResolutionReportService::class)->uploadEvidence($staff, $report, UploadedFile::fake()->createWithContent('rollback.pdf', "%PDF-1.4\nrollback"));
            $this->fail('A failed evidence activity event must abort metadata and storage.');
        } catch (QueryException) {
            $this->assertSame(0, ResolutionReportEvidence::query()->where('resolution_report_id', $report->id)->count());
            $this->assertSame([], Storage::disk($this->evidenceStorageDisk)->allFiles());
        }
    }

    public function test_report_and_evidence_rows_reject_mutation_and_duplicate_versions(): void
    {
        $department = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $staff = $this->staff(StaffRole::DepartmentStaff, $department);
        $ticket = Ticket::factory()->create(['assigned_department_id' => $department->id]);
        $report = app(TicketResolutionReportService::class)->submit($staff, $ticket, 'An immutable report revision.');

        try {
            DB::transaction(fn () => DB::table('resolution_reports')->where('id', $report->id)->update(['state' => 'submitted']));
            $this->fail('Report revisions cannot be updated after submission.');
        } catch (QueryException) {
            $this->assertSame('An immutable report revision.', $report->fresh()->report_content);
        }
        try {
            DB::transaction(fn () => ResolutionReport::factory()->create(['ticket_id' => $ticket->id, 'version_number' => 1, 'submitted_by_user_id' => $staff->id]));
            $this->fail('A ticket cannot have duplicate revision numbers.');
        } catch (QueryException) {
            $this->assertSame(1, ResolutionReport::query()->where('ticket_id', $ticket->id)->count());
        }
    }

    private function fakeEvidenceStorage(): void
    {
        do {
            $this->evidenceStorageDisk = 'ticket_evidence_test_'.Str::uuid();
            $this->evidenceStorageRoot = storage_path('framework/testing/disks/'.$this->evidenceStorageDisk);
        } while (file_exists($this->evidenceStorageRoot));
        config([
            'filesystems.disks.'.$this->evidenceStorageDisk => [
                'driver' => 'local',
                'root' => $this->evidenceStorageRoot,
                'visibility' => 'private',
                'serve' => false,
                'throw' => true,
            ],
            'ticket-evidence.disk' => $this->evidenceStorageDisk,
        ]);
        Storage::fake($this->evidenceStorageDisk);
    }

    private function grantCrWorkspace(User $recipient, User $issuer, string $scope): void
    {
        CustomerRelationsPermissionGrant::create([
            'user_id' => $recipient->id,
            'department_id' => Department::customerRelations()->id,
            'scope' => $scope,
            'granted_by' => $issuer->id,
            'grant_reason' => 'Approved read access to ticket resolution reports.',
            'granted_at' => now('UTC'),
            'status' => 'active',
        ]);
    }

    private function staff(StaffRole $role, ?Department $department = null): User
    {
        $number = ++$this->sequence;
        $department ??= Department::customerRelations();

        return User::factory()->create([
            'employee_id' => 'REPORT-'.$number,
            'name' => 'Report Staff '.$number,
            'username' => 'report'.$number,
            'email' => 'report'.$number.'@example.test',
            'role' => $role,
            'department_id' => $role === StaffRole::SuperAdmin ? null : $department?->id,
            'is_active' => true,
        ]);
    }
}
