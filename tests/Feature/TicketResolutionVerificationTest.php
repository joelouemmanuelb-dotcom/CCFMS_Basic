<?php

namespace Tests\Feature;

use App\Enums\ResolutionDecision;
use App\Enums\StaffRole;
use App\Enums\TicketCrPermission;
use App\Enums\TicketEventType;
use App\Enums\TicketStatus;
use App\Models\CustomerRelationsPermissionGrant;
use App\Models\Department;
use App\Models\ResolutionReport;
use App\Models\ResolutionVerification;
use App\Models\SystemHistoryEvent;
use App\Models\Ticket;
use App\Models\TicketAccessToken;
use App\Models\TicketEvent;
use App\Models\User;
use App\Services\TicketAccessService;
use App\Services\TicketCrGrantService;
use App\Services\TicketLifecycleService;
use App\Services\TicketResolutionReportService;
use App\Services\TicketResolutionVerificationService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TicketResolutionVerificationTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    public function test_resolution_requires_a_submitted_report_and_a_current_verified_decision(): void
    {
        [$ticket, $staff] = $this->ticketAndStaff();
        $this->moveToInProgress($staff, $ticket);

        try {
            app(TicketLifecycleService::class)->transition($staff, $ticket, TicketStatus::Resolved);
            $this->fail('Resolution without a report must be blocked.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $this->submitReport($staff, $ticket);
        try {
            app(TicketLifecycleService::class)->transition($staff, $ticket, TicketStatus::Resolved);
            $this->fail('Resolution without verification must be blocked.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }
        $this->assertSame(TicketStatus::InProgress, $ticket->fresh()->status);
    }

    public function test_cr_verification_requires_completion_scope_and_both_ticket_grants(): void
    {
        [$ticket, $staff] = $this->ticketAndStaff();
        $report = $this->submitReport($staff, $ticket);
        [$cr, $issuer] = $this->crAndIssuer();
        $this->grantWorkspace($cr, $issuer, 'completion_reviews');
        app(TicketCrGrantService::class)->issue($issuer, $ticket, $cr, [TicketCrPermission::Review], null, null);

        $this->actingAs($cr)->get(route('tickets.resolution-verifications.index'))->assertOk()->assertDontSee($ticket->public_reference);
        $this->postDecision($ticket, $report, $cr, null)->assertNotFound();

        app(TicketCrGrantService::class)->issue($issuer, $ticket, $cr, [TicketCrPermission::ResolutionVerify], null, null);
        $this->actingAs($cr)->get(route('tickets.resolution-verifications.index'))->assertSee($ticket->public_reference);
        $this->get(route('tickets.resolution-reports.show', [$ticket, $report]))->assertOk()->assertSee('Record verification decision');

        $verificationGrant = $ticket->crPermissionGrants()->where('recipient_user_id', $cr->id)->where('permission', TicketCrPermission::ResolutionVerify->value)->firstOrFail();
        app(TicketCrGrantService::class)->revoke($issuer, $verificationGrant, 'Verification access removed.');
        $this->postDecision($ticket, $report, $cr, null)->assertNotFound();
    }

    public function test_expired_workspace_and_ticket_grants_do_not_allow_verification(): void
    {
        [$ticket, $staff] = $this->ticketAndStaff();
        $report = $this->submitReport($staff, $ticket);
        [$cr, $issuer] = $this->crAndIssuer();
        $this->grantWorkspace($cr, $issuer, 'completion_reviews')->update(['expires_at' => now('UTC')->subSecond()]);
        app(TicketCrGrantService::class)->issue($issuer, $ticket, $cr, [TicketCrPermission::Review, TicketCrPermission::ResolutionVerify], now('UTC')->subSecond(), 'Expired verification grant.');

        $this->actingAs($cr)->get(route('tickets.resolution-verifications.index'))->assertNotFound();
        $this->postDecision($ticket, $report, $cr, null)->assertNotFound();
        $this->assertSame(0, ResolutionVerification::query()->count());
    }

    public function test_successful_verification_is_bound_to_report_revision_and_audit_excludes_reason(): void
    {
        [$ticket, $staff] = $this->ticketAndStaff();
        $this->moveToInProgress($staff, $ticket);
        $report = $this->submitReport($staff, $ticket);
        [$cr] = $this->grantVerifier($ticket);
        $privateReason = 'Confidential internal review rationale not for ordinary history.';

        $this->postDecision($ticket, $report, $cr, null, [
            'decision' => ResolutionDecision::Verified->value,
            'decision_reason' => $privateReason,
        ])->assertRedirect(route('tickets.resolution-reports.show', [$ticket, $report]));

        $decision = ResolutionVerification::query()->sole();
        $this->assertSame($report->id, $decision->resolution_report_id);
        $this->assertSame(1, $decision->report_version_number);
        $this->assertSame($cr->id, $decision->verifier_user_id);
        $this->assertSame($privateReason, $decision->decision_reason);
        $this->assertNotSame($privateReason, DB::table('resolution_verifications')->where('id', $decision->id)->value('decision_reason'));
        $this->assertDatabaseHas('ticket_events', ['ticket_id' => $ticket->id, 'event_type' => TicketEventType::ResolutionVerificationDecided->value]);
        $event = TicketEvent::query()->where('event_type', TicketEventType::ResolutionVerificationDecided->value)->sole();
        $this->assertSame(['resolution_verification_id', 'resolution_report_id', 'version_number', 'decision'], array_keys($event->safeDetails()));
        $history = SystemHistoryEvent::query()->where('event_type', 'ticket.resolution_verification_decided')->sole();
        $this->assertStringNotContainsString($privateReason, json_encode($history->details));
        $this->assertSame(TicketStatus::InProgress, $ticket->fresh()->status);

        $ticket = app(TicketLifecycleService::class)->transition($staff, $ticket, TicketStatus::Resolved);
        $this->assertSame(TicketStatus::Resolved, $ticket->status);
        $ticket = app(TicketLifecycleService::class)->transition($staff, $ticket, TicketStatus::Closed);
        $this->assertSame(TicketStatus::Closed, $ticket->status);
    }

    public function test_changes_requested_and_rejected_return_ticket_to_in_progress(): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-12-23 09:00:00 UTC'));

        foreach ([ResolutionDecision::ChangesRequested, ResolutionDecision::Rejected] as $decision) {
            [$ticket, $staff] = $this->ticketAndStaff();
            $report = $this->submitReport($staff, $ticket);
            [$cr] = $this->grantVerifier($ticket);
            $ticket->forceFill([
                'status' => TicketStatus::Resolved,
                'resolved_at' => now('UTC')->subHours(2),
                'closed_at' => now('UTC')->subHour(),
                'done_confirmed_at' => now('UTC')->subHours(2),
                'customer_access_expires_at' => now('UTC')->addHours(46),
                'archived_at' => now('UTC')->subMinute(),
            ])->save();

            $this->postDecision($ticket, $report, $cr, null, [
                'decision' => $decision->value,
                'decision_reason' => 'Please correct the evidence summary.',
            ])->assertRedirect();

            $this->assertSame(TicketStatus::InProgress, $ticket->fresh()->status);
            $this->assertNull($ticket->fresh()->resolved_at);
            $this->assertNull($ticket->fresh()->closed_at);
            $this->assertNull($ticket->fresh()->done_confirmed_at);
            $this->assertNull($ticket->fresh()->customer_access_expires_at);
            $this->assertNull($ticket->fresh()->archived_at);
            $this->assertSame($decision, ResolutionVerification::query()->where('resolution_report_id', $report->id)->sole()->decision);
            $this->assertModelExists($report->fresh());
        }
    }

    public function test_new_report_revision_invalidates_approval_and_preserves_old_decisions(): void
    {
        [$ticket, $staff] = $this->ticketAndStaff();
        $this->moveToInProgress($staff, $ticket);
        $first = $this->submitReport($staff, $ticket, 'First report revision.');
        [$cr] = $this->grantVerifier($ticket);
        $this->postDecision($ticket, $first, $cr, null)->assertRedirect();

        $second = $this->submitReport($staff, $ticket, 'Second report revision.');
        $this->assertSame(1, ResolutionVerification::query()->where('resolution_report_id', $first->id)->count());
        $this->assertSame(0, ResolutionVerification::query()->where('resolution_report_id', $second->id)->count());
        try {
            app(TicketLifecycleService::class)->transition($staff, $ticket, TicketStatus::Resolved);
            $this->fail('The previous revision approval must not authorize the new report.');
        } catch (ValidationException) {
            $this->assertSame(TicketStatus::InProgress, $ticket->fresh()->status);
        }

        $this->postDecision($ticket, $first, $cr, null)->assertSessionHasErrors('resolution_report');
        $this->postDecision($ticket, $second, $cr, null)->assertRedirect();
        $this->assertSame([1, 2], ResolutionVerification::query()->whereIn('resolution_report_id', [$first->id, $second->id])->orderBy('report_version_number')->pluck('report_version_number')->all());
    }

    public function test_customer_access_token_survives_reopening_and_reresolution_until_the_new_deadline(): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-12-23 09:00:00 UTC'));
        [$ticket, $staff] = $this->ticketAndStaff();
        $this->moveToInProgress($staff, $ticket);
        $report = $this->submitReport($staff, $ticket);
        [$cr] = $this->grantVerifier($ticket);
        $this->postDecision($ticket, $report, $cr, null)->assertRedirect();
        $rawToken = app(TicketAccessService::class)->issue($ticket);
        $accessToken = TicketAccessToken::query()->where('ticket_id', $ticket->id)->sole();
        $absoluteExpiry = now('UTC')->addDays(90);
        $this->assertSame($absoluteExpiry->toDateTimeString(), $accessToken->expires_at->toDateTimeString());
        app(TicketLifecycleService::class)->transition($staff, $ticket, TicketStatus::Resolved);
        $firstResolutionDeadline = now('UTC')->addHours(48);
        $this->assertSame($firstResolutionDeadline->toDateTimeString(), $ticket->fresh()->customer_access_expires_at->toDateTimeString());
        $this->post(route('ticket.access.confirm.store', ['token' => $rawToken]))->assertRedirect(route('customer-tickets.show', $ticket->public_reference));
        $this->get(route('customer-tickets.show', $ticket->public_reference))->assertOk();

        $this->travelTo(now('UTC')->addHours(24));
        app(TicketLifecycleService::class)->transition($staff, $ticket, TicketStatus::Open);
        $this->assertNull($ticket->fresh()->resolved_at);
        $this->assertNull($ticket->fresh()->closed_at);
        $this->assertNull($ticket->fresh()->done_confirmed_at);
        $this->assertNull($ticket->fresh()->customer_access_expires_at);
        $this->assertNull($ticket->fresh()->archived_at);
        $this->get(route('customer-tickets.show', $ticket->public_reference))->assertOk();
        app(TicketLifecycleService::class)->transition($staff, $ticket, TicketStatus::InProgress);

        try {
            app(TicketLifecycleService::class)->transition($staff, $ticket, TicketStatus::Resolved);
            $this->fail('A reopening event must stale the earlier verification.');
        } catch (ValidationException) {
            $this->assertSame(TicketStatus::InProgress, $ticket->fresh()->status);
        }
        $previousDecisionId = ResolutionVerification::query()->sole()->id;
        $this->postDecision($ticket, $report, $cr, $previousDecisionId)->assertRedirect();
        $this->assertSame(2, ResolutionVerification::query()->count());
        app(TicketLifecycleService::class)->transition($staff, $ticket, TicketStatus::Resolved);
        $this->assertSame(TicketStatus::Resolved, $ticket->fresh()->status);
        $secondResolutionDeadline = now('UTC')->addHours(48);
        $this->assertSame($secondResolutionDeadline->toDateTimeString(), $ticket->fresh()->customer_access_expires_at->toDateTimeString());
        $this->assertSame($absoluteExpiry->toDateTimeString(), $accessToken->fresh()->expires_at->toDateTimeString());
        $this->get(route('customer-tickets.show', $ticket->public_reference))->assertOk();

        $this->travelTo($secondResolutionDeadline);
        $this->get(route('customer-tickets.show', $ticket->public_reference))->assertNotFound();
    }

    public function test_stale_decisions_and_repeat_decisions_without_reopening_are_rejected(): void
    {
        [$ticket, $staff] = $this->ticketAndStaff();
        $report = $this->submitReport($staff, $ticket);
        [$cr] = $this->grantVerifier($ticket);
        $this->postDecision($ticket, $report, $cr, null)->assertRedirect();
        $this->postDecision($ticket, $report, $cr, null)->assertSessionHasErrors('decision');
        $this->postDecision($ticket, $report, $cr, 9999)->assertSessionHasErrors('decision');
        $this->assertSame(1, ResolutionVerification::query()->count());
    }

    public function test_admin_super_admin_and_wrong_department_staff_cannot_verify_or_submit_reports(): void
    {
        [$ticket, $staff, $department] = $this->ticketAndStaff();
        $report = $this->submitReport($staff, $ticket);
        $admin = $this->staff(StaffRole::Admin, Department::customerRelations());
        $superAdmin = $this->staff(StaffRole::SuperAdmin);
        $wrongDepartment = Department::create(['name' => 'Other', 'code' => 'OTHER']);
        $outsider = $this->staff(StaffRole::DepartmentStaff, $wrongDepartment);

        $this->actingAs($admin)->post(route('tickets.resolution-reports.store', $ticket), ['report_content' => 'Not authorized.'])->assertNotFound();
        $this->actingAs($superAdmin)->post(route('tickets.resolution-reports.store', $ticket), ['report_content' => 'Not authorized.'])->assertNotFound();
        $this->get(route('tickets.resolution-reports.show', [$ticket, $report]))->assertOk()->assertSee($report->report_content);
        $this->actingAs($outsider)->post(route('tickets.resolution-reports.store', $ticket), ['report_content' => 'Not authorized.'])->assertNotFound();
        $this->actingAs($admin)->postDecision($ticket, $report, null)->assertNotFound();
        $this->actingAs($superAdmin)->postDecision($ticket, $report, null)->assertNotFound();
        $this->assertSame(1, ResolutionReport::query()->where('ticket_id', $ticket->id)->count());
        $this->assertSame(0, ResolutionVerification::query()->count());
    }

    public function test_audit_failure_rolls_back_verification_and_related_status_change(): void
    {
        [$ticket, $staff] = $this->ticketAndStaff();
        $report = $this->submitReport($staff, $ticket);
        [$cr] = $this->grantVerifier($ticket);
        $ticket->forceFill(['status' => TicketStatus::Resolved, 'resolved_at' => now('UTC')])->save();
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE FUNCTION reject_verification_activity() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    RAISE EXCEPTION 'test failure';
                END;
                $$
                SQL);
            DB::unprepared("CREATE TRIGGER reject_verification_activity BEFORE INSERT ON ticket_events FOR EACH ROW WHEN (NEW.event_type = 'resolution_verification_decided') EXECUTE FUNCTION reject_verification_activity()");
        } else {
            DB::statement("CREATE TRIGGER reject_verification_activity BEFORE INSERT ON ticket_events WHEN NEW.event_type = 'resolution_verification_decided' BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        }

        try {
            app(TicketResolutionVerificationService::class)->decide($cr, $ticket, $report, ResolutionDecision::Rejected, 'This reason must not persist.', null);
            $this->fail('A failed activity record must roll back the verification.');
        } catch (QueryException) {
            $this->assertSame(0, ResolutionVerification::query()->count());
            $this->assertSame(TicketStatus::Resolved, $ticket->fresh()->status);
            $this->assertSame(0, TicketEvent::query()->where('event_type', TicketEventType::ResolutionVerificationDecided->value)->count());
        }
    }

    public function test_verification_rows_are_append_only_and_reason_is_hidden_from_serialization(): void
    {
        [$ticket, $staff] = $this->ticketAndStaff();
        $report = $this->submitReport($staff, $ticket);
        [$cr] = $this->grantVerifier($ticket);
        $this->postDecision($ticket, $report, $cr, null, ['decision_reason' => 'A private review reason.'])->assertRedirect();
        $verification = ResolutionVerification::query()->sole();
        $this->assertArrayNotHasKey('decision_reason', $verification->toArray());

        try {
            DB::transaction(fn () => DB::table('resolution_verifications')->where('id', $verification->id)->update(['decision' => ResolutionDecision::Rejected->value]));
            $this->fail('Verification records cannot be updated.');
        } catch (QueryException) {
            $this->assertSame(ResolutionDecision::Verified, $verification->fresh()->decision);
        }
    }

    public function test_database_rejects_a_verification_version_that_does_not_match_its_report(): void
    {
        [$ticket, $staff] = $this->ticketAndStaff();
        $report = $this->submitReport($staff, $ticket);
        [$cr] = $this->grantVerifier($ticket);

        try {
            DB::transaction(fn () => ResolutionVerification::factory()->create([
                'resolution_report_id' => $report->id,
                'report_version_number' => $report->version_number + 1,
                'verifier_user_id' => $cr->id,
            ]));
            $this->fail('The database must reject a verification that identifies a different report version.');
        } catch (QueryException) {
            $this->assertSame(0, ResolutionVerification::query()->count());
        }
    }

    private function ticketAndStaff(): array
    {
        $department = Department::create(['name' => 'Loans '.(++$this->sequence), 'code' => 'L'.$this->sequence]);
        $staff = $this->staff(StaffRole::DepartmentStaff, $department);
        $ticket = Ticket::factory()->create(['assigned_department_id' => $department->id]);

        return [$ticket, $staff, $department];
    }

    private function staff(StaffRole $role, ?Department $department = null): User
    {
        $number = ++$this->sequence;
        $department ??= Department::customerRelations();

        return User::factory()->create([
            'employee_id' => 'VERIFY-'.$number,
            'name' => 'Verify Staff '.$number,
            'username' => 'verify'.$number,
            'email' => 'verify'.$number.'@example.test',
            'role' => $role,
            'department_id' => $role === StaffRole::SuperAdmin ? null : $department?->id,
            'is_active' => true,
        ]);
    }

    private function submitReport(User $staff, Ticket $ticket, string $content = 'The reported issue was corrected and verified.'): ResolutionReport
    {
        return app(TicketResolutionReportService::class)->submit($staff, $ticket, $content);
    }

    private function moveToInProgress(User $staff, Ticket $ticket): void
    {
        app(TicketLifecycleService::class)->transition($staff, $ticket, TicketStatus::Open);
        app(TicketLifecycleService::class)->transition($staff, $ticket, TicketStatus::InProgress);
    }

    private function crAndIssuer(): array
    {
        return [$this->staff(StaffRole::Cr), $this->staff(StaffRole::SuperAdmin)];
    }

    private function grantVerifier(Ticket $ticket): array
    {
        [$cr, $issuer] = $this->crAndIssuer();
        $this->grantWorkspace($cr, $issuer, 'completion_reviews');
        app(TicketCrGrantService::class)->issue($issuer, $ticket, $cr, [TicketCrPermission::Review, TicketCrPermission::ResolutionVerify], null, 'Assigned resolution verification duty.');

        return [$cr, $issuer];
    }

    private function grantWorkspace(User $recipient, User $issuer, string $scope): CustomerRelationsPermissionGrant
    {
        return CustomerRelationsPermissionGrant::create([
            'user_id' => $recipient->id,
            'department_id' => Department::customerRelations()->id,
            'scope' => $scope,
            'granted_by' => $issuer->id,
            'grant_reason' => 'Approved access for ticket resolution verification.',
            'granted_at' => now('UTC'),
            'status' => 'active',
        ]);
    }

    private function postDecision(Ticket $ticket, ResolutionReport $report, ?User $actor, ?int $expectedId = null, array $overrides = []): TestResponse
    {
        $payload = [
            'decision' => ResolutionDecision::Verified->value,
            'decision_reason' => null,
            'expected_latest_decision_id' => $expectedId,
            'confirmation' => '1',
        ];

        if ($actor !== null) {
            $this->actingAs($actor);
        }

        return $this->post(route('tickets.resolution-reports.verification.store', [$ticket, $report]), array_replace($payload, $overrides));
    }
}
