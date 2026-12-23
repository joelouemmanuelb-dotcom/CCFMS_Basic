<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Enums\TicketIntakeChannel;
use App\Enums\TicketIntakeSource;
use App\Enums\TicketPermissionScope;
use App\Models\CustomerRelationsPermissionGrant;
use App\Models\Department;
use App\Models\SystemHistoryEvent;
use App\Models\Ticket;
use App\Models\TicketAccessToken;
use App\Models\User;
use App\Services\TicketAccessService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TicketIntakeAndAccessTest extends TestCase
{
    use RefreshDatabase;

    private int $userSequence = 0;

    public function test_public_submission_records_safe_ticket_data_and_shows_access_link_once(): void
    {
        $department = $this->eligibleDepartment();
        $originalDepartmentName = $department->name;
        $this->get(route('public-tickets.create'))->assertOk()->assertSee('Draft requiring VITRUWASCO organizational review', false);
        $submissionKey = (string) session('ticket_submission_key');
        $payload = $this->publicPayload($department, $submissionKey);

        $response = $this->post(route('public-tickets.store'), $payload)->assertOk()->assertSee('Submission received');
        $ticket = Ticket::query()->firstOrFail();
        $accessUrl = (string) $response->viewData('accessUrl');
        $rawToken = basename((string) parse_url($accessUrl, PHP_URL_PATH));

        $this->assertSame(TicketIntakeSource::CustomerSubmitted, $ticket->intake_source);
        $this->assertSame(TicketIntakeChannel::PublicWeb, $ticket->intake_channel);
        $this->assertSame('normal', $ticket->priority->value);
        $this->assertSame($department->id, $ticket->customer_selected_department_id);
        $this->assertSame($originalDepartmentName, $ticket->customer_selected_department_name);
        $department->update(['name' => 'Renamed after ticket intake']);
        $this->assertSame($originalDepartmentName, $ticket->fresh()->customer_selected_department_name);
        $this->assertNotNull($ticket->privacy_acknowledged_at);
        $this->assertSame(1, Ticket::query()->count());
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/i', $rawToken);
        $this->assertDatabaseHas('ticket_access_tokens', ['ticket_id' => $ticket->id, 'token_hash' => hash('sha256', $rawToken), 'revoked_at' => null]);
        $this->assertDatabaseMissing('ticket_access_tokens', ['token_hash' => $rawToken]);
        $this->assertNotSame('A broken water meter needs inspection.', DB::table('tickets')->where('id', $ticket->id)->value('customer_description'));
        $this->assertDatabaseHas('ticket_events', ['ticket_id' => $ticket->id, 'event_type' => 'customer_submitted', 'actor_type' => 'customer']);
        $history = SystemHistoryEvent::query()->where('event_type', 'ticket.customer_submitted')->firstOrFail();
        $this->assertSame(['ticket_id', 'category', 'priority', 'intake_source'], array_keys($history->details));
        $this->assertStringNotContainsString($rawToken, json_encode($history->toArray(), JSON_THROW_ON_ERROR));
        $linkHistory = SystemHistoryEvent::query()->where('event_type', 'ticket.access_link_issued')->firstOrFail();
        $this->assertSame(['ticket_id' => $ticket->id, 'access_link_action' => 'issued'], $linkHistory->details);
        $this->assertStringNotContainsString($rawToken, json_encode($linkHistory->toArray(), JSON_THROW_ON_ERROR));
        $this->assertSame(0, DB::table('notifications')->count());

        $retryResponse = $this->post(route('public-tickets.store'), $payload)->assertOk();
        $replacementToken = basename((string) parse_url((string) $retryResponse->viewData('accessUrl'), PHP_URL_PATH));
        $this->assertSame(1, Ticket::query()->count());
        $this->assertSame(2, TicketAccessToken::query()->where('ticket_id', $ticket->id)->count());
        $this->assertNotNull(TicketAccessToken::query()->where('token_hash', hash('sha256', $rawToken))->value('revoked_at'));
        $this->assertDatabaseHas('ticket_access_tokens', ['token_hash' => hash('sha256', $replacementToken), 'revoked_at' => null]);
    }

    public function test_public_submission_requires_a_contact_method_and_privacy_acknowledgment(): void
    {
        $department = $this->eligibleDepartment();
        $this->get(route('public-tickets.create'))->assertOk();
        $payload = $this->publicPayload($department, (string) session('ticket_submission_key'));
        unset($payload['customer_email'], $payload['customer_phone'], $payload['privacy_acknowledged']);

        $this->post(route('public-tickets.store'), $payload)
            ->assertSessionHasErrors(['customer_email', 'privacy_acknowledged']);

        $this->assertSame(0, Ticket::query()->count());
        $this->assertSame(0, TicketAccessToken::query()->count());
    }

    public function test_inactive_department_cannot_be_selected_for_public_intake(): void
    {
        $department = $this->nonCrDepartment();
        $this->get(route('public-tickets.create'))->assertOk();
        $department->update(['is_active' => false]);
        $payload = $this->publicPayload($department, (string) session('ticket_submission_key'));

        $this->post(route('public-tickets.store'), $payload)->assertSessionHasErrors('customer_selected_department_id');

        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_staff_encoded_intake_preserves_encoder_snapshot_and_department_rules(): void
    {
        $department = $this->nonCrDepartment();
        $otherDepartment = $this->anotherDepartment($department);
        $staff = $this->staff(StaffRole::DepartmentStaff, $department);
        $payload = $this->staffPayload($department);

        $response = $this->actingAs($staff)->post(route('tickets.store'), $payload)->assertOk()->assertSee('Customer submission saved');
        $ticket = Ticket::query()->firstOrFail();
        $this->assertSame(TicketIntakeSource::StaffEncoded, $ticket->intake_source);
        $this->assertSame(TicketIntakeChannel::StaffEncoded, $ticket->intake_channel);
        $this->assertSame($staff->id, $ticket->encoded_by_user_id);
        $this->assertSame($staff->name, $ticket->encoded_by_snapshot['name']);
        $this->assertSame($department->name, $ticket->customer_selected_department_name);
        $this->assertDatabaseHas('ticket_events', ['ticket_id' => $ticket->id, 'event_type' => 'staff_encoded', 'actor_user_id' => $staff->id]);
        $this->assertFalse($response->viewData('canManageAccessLinks'));

        $payload['customer_selected_department_id'] = $otherDepartment->id;
        $this->post(route('tickets.store'), $payload)->assertSessionHasErrors('customer_selected_department_id');
        $this->assertSame(1, Ticket::query()->count());
    }

    public function test_admin_and_super_admin_can_encode_for_any_active_department(): void
    {
        $department = $this->eligibleDepartment();
        $otherDepartment = $this->anotherDepartment($department);
        foreach ([StaffRole::Admin, StaffRole::SuperAdmin] as $role) {
            $admin = $this->staff($role, $role === StaffRole::SuperAdmin ? null : $department);
            $this->actingAs($admin)->post(route('tickets.store'), $this->staffPayload($otherDepartment))
                ->assertOk()->assertSee('Customer submission saved');
        }

        $this->assertSame(2, Ticket::query()->count());
        $this->assertSame($otherDepartment->id, Ticket::query()->firstOrFail()->customer_selected_department_id);
    }

    public function test_cr_intake_requires_active_unrevoked_unexpired_grant(): void
    {
        $crDepartment = Department::customerRelations();
        $cr = $this->staff(StaffRole::Cr, $crDepartment);
        $department = $this->eligibleDepartment();
        $payload = $this->staffPayload($department);

        $this->actingAs($cr)->get(route('tickets.create'))->assertForbidden();
        $grant = CustomerRelationsPermissionGrant::create([
            'user_id' => $cr->id,
            'department_id' => $crDepartment->id,
            'scope' => TicketPermissionScope::IntakeCreate->value,
            'granted_by' => $this->staff(StaffRole::SuperAdmin)->id,
            'grant_reason' => 'Authorized ticket intake coverage.',
            'granted_at' => now('UTC'),
            'expires_at' => now('UTC')->addDay(),
            'status' => 'active',
        ]);
        $this->get(route('tickets.create'))->assertOk();
        $this->post(route('tickets.store'), $payload)->assertOk();

        $grant->update(['expires_at' => now('UTC')->subSecond()]);
        $this->get(route('tickets.create'))->assertForbidden();
        $grant->update(['expires_at' => now('UTC')->addDay()]);
        $grant->update(['status' => 'revoked', 'revoked_at' => now('UTC')]);
        $this->get(route('tickets.create'))->assertForbidden();
        $this->assertSame(1, Ticket::query()->count());
    }

    public function test_customer_access_link_replacement_revokes_expired_unrevoked_tokens(): void
    {
        $department = $this->eligibleDepartment();
        $ticket = Ticket::factory()->create([
            'customer_selected_department_id' => $department->id,
            'customer_selected_department_name' => $department->name,
            'customer_selected_department_code' => $department->code,
        ]);
        $admin = $this->staff(StaffRole::Admin, $department);
        $first = app(TicketAccessService::class)->issue($ticket, $admin);
        DB::table('ticket_access_tokens')->where('ticket_id', $ticket->id)->update(['expires_at' => now('UTC')->subSecond()]);

        $response = $this->actingAs($admin)->post(route('tickets.access-link.store', $ticket))->assertOk();
        $replacement = basename((string) parse_url((string) $response->viewData('accessUrl'), PHP_URL_PATH));

        $this->assertSame(2, TicketAccessToken::query()->where('ticket_id', $ticket->id)->count());
        $this->assertDatabaseHas('ticket_access_tokens', ['token_hash' => hash('sha256', $first), 'revoked_at' => now('UTC')->toDateTimeString()]);
        $this->assertDatabaseHas('ticket_access_tokens', ['token_hash' => hash('sha256', $replacement), 'revoked_at' => null]);
        $this->assertDatabaseMissing('ticket_access_tokens', ['token_hash' => $first]);
        $this->assertSame(2, SystemHistoryEvent::query()->where('event_type', 'ticket.access_link_issued')->count());
        $latestLinkEvent = SystemHistoryEvent::query()->where('event_type', 'ticket.access_link_issued')->latest('id')->firstOrFail();
        $this->assertSame('replaced', $latestLinkEvent->details['access_link_action']);
    }

    public function test_department_staff_cannot_issue_access_links_but_cr_grant_can(): void
    {
        $department = $this->eligibleDepartment();
        $ticket = Ticket::factory()->create([
            'customer_selected_department_id' => $department->id,
            'customer_selected_department_name' => $department->name,
            'customer_selected_department_code' => $department->code,
        ]);
        $staff = $this->staff(StaffRole::DepartmentStaff, $department);
        $this->actingAs($staff)->post(route('tickets.access-link.store', $ticket))->assertForbidden();
        $this->assertSame(0, TicketAccessToken::query()->count());

        $crDepartment = Department::customerRelations();
        $cr = $this->staff(StaffRole::Cr, $crDepartment);
        CustomerRelationsPermissionGrant::create([
            'user_id' => $cr->id,
            'department_id' => $crDepartment->id,
            'scope' => TicketPermissionScope::AccessLinksManage->value,
            'granted_by' => $this->staff(StaffRole::SuperAdmin)->id,
            'grant_reason' => 'Authorized access link issuance.',
            'granted_at' => now('UTC'),
            'status' => 'active',
        ]);

        $this->actingAs($cr)->post(route('tickets.access-link.store', $ticket))->assertOk();
        $this->assertSame(1, TicketAccessToken::query()->count());
    }

    public function test_get_confirmation_does_not_grant_access_or_expose_ticket_details(): void
    {
        $ticket = Ticket::factory()->create();
        $rawToken = app(TicketAccessService::class)->issue($ticket);

        $response = $this->get(route('ticket.access.confirm', ['token' => $rawToken]))
            ->assertOk()->assertSee('Confirm access to your ticket')->assertDontSee($ticket->public_reference);

        $this->assertSame([], session(TicketAccessService::SESSION_KEY, []));
        $response->assertHeader('Cache-Control', 'no-store, private');
        $response->assertHeader('Referrer-Policy', 'no-referrer');
    }

    public function test_post_confirmation_grants_multiple_tickets_and_preserves_staff_auth_and_session_data(): void
    {
        $firstTicket = Ticket::factory()->create();
        $secondTicket = Ticket::factory()->create();
        $firstToken = app(TicketAccessService::class)->issue($firstTicket);
        $secondToken = app(TicketAccessService::class)->issue($secondTicket);
        $staff = $this->staff(StaffRole::Admin, Department::customerRelations());
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.77'])->withSession(['existing_application_value' => 'preserved']);
        $this->post(route('login.store'), ['identifier' => $staff->username, 'password' => 'safe-password'])
            ->assertRedirect(route('dashboard'));
        $sessionKey = auth()->guard()->getName();
        $this->assertAuthenticatedAs($staff);
        $this->assertSame($staff->id, session($sessionKey));

        $this->post(route('ticket.access.confirm.store', ['token' => $firstToken]))
            ->assertRedirect(route('customer-tickets.show', ['reference' => $firstTicket->public_reference]));
        $this->assertAuthenticatedAs($staff);
        $this->assertSame($staff->id, session($sessionKey));
        $this->assertSame('preserved', session('existing_application_value'));

        $this->post(route('ticket.access.confirm.store', ['token' => $secondToken]))
            ->assertRedirect(route('customer-tickets.show', ['reference' => $secondTicket->public_reference]));
        $this->get(route('customer-tickets.index'))->assertOk()
            ->assertSee($firstTicket->public_reference)->assertSee($secondTicket->public_reference);
        $this->get(route('customer-tickets.show', ['reference' => $firstTicket->public_reference]))
            ->assertOk()->assertSee($firstTicket->subject)->assertSee($firstTicket->customer_description);
        $unrelatedTicket = Ticket::factory()->create();
        $this->get(route('customer-tickets.show', ['reference' => $unrelatedTicket->public_reference]))->assertNotFound();
        $this->assertAuthenticatedAs($staff);
        $this->assertNull(TicketAccessToken::query()->where('token_hash', hash('sha256', $firstToken))->sole()->revoked_at);
    }

    public function test_revoked_expired_and_unknown_tokens_have_the_same_generic_failure(): void
    {
        $ticket = Ticket::factory()->create();
        $access = app(TicketAccessService::class);
        $revoked = $access->issue($ticket);
        $expired = $access->issue($ticket);
        DB::table('ticket_access_tokens')->where('token_hash', hash('sha256', $expired))->update(['expires_at' => now('UTC')->subSecond()]);
        $unknown = str_repeat('a', 64);

        $responses = [];
        foreach ([$revoked, $expired, $unknown] as $token) {
            $responses[] = $this->post(route('ticket.access.confirm.store', ['token' => $token]))
                ->assertNotFound()->getContent();
        }

        $this->assertSame($responses[0], $responses[1]);
        $this->assertSame($responses[1], $responses[2]);
        $this->get(route('customer-tickets.show', ['reference' => $ticket->public_reference]))->assertNotFound();
    }

    public function test_access_token_uses_an_exact_90_day_absolute_expiry(): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-12-23 09:00:00 UTC'));
        $ticket = Ticket::factory()->create();
        $service = app(TicketAccessService::class);
        $rawToken = $service->issue($ticket);
        $absoluteExpiry = now('UTC')->addDays(90);
        $token = TicketAccessToken::query()->where('ticket_id', $ticket->id)->sole();

        $this->assertSame($absoluteExpiry->toDateTimeString(), $token->expires_at->toDateTimeString());
        $this->assertNotNull($service->validToken($rawToken));

        $this->travelTo($absoluteExpiry->copy()->subSecond());
        $this->assertNotNull($service->validToken($rawToken));
        $this->travelTo($absoluteExpiry);
        $this->assertNull($service->validToken($rawToken));
    }

    public function test_existing_customer_session_expires_at_the_token_absolute_expiry(): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-12-23 09:00:00 UTC'));
        $ticket = Ticket::factory()->create();
        $rawToken = app(TicketAccessService::class)->issue($ticket);
        $token = TicketAccessToken::query()->where('ticket_id', $ticket->id)->sole();
        $absoluteExpiry = $token->expires_at->copy();
        $this->post(route('ticket.access.confirm.store', ['token' => $rawToken]))->assertRedirect();

        $this->travelTo($absoluteExpiry->copy()->subSecond());
        $this->get(route('customer-tickets.show', $ticket->public_reference))->assertOk();

        $this->travelTo($absoluteExpiry);
        $this->get(route('customer-tickets.show', $ticket->public_reference))->assertNotFound();
    }

    public function test_revoking_a_token_removes_existing_customer_session_access(): void
    {
        $ticket = Ticket::factory()->create();
        $service = app(TicketAccessService::class);
        $token = $service->issue($ticket);
        $this->post(route('ticket.access.confirm.store', ['token' => $token]))->assertRedirect();
        $service->issue($ticket);

        $this->get(route('customer-tickets.show', ['reference' => $ticket->public_reference]))->assertNotFound();
    }

    public function test_database_allows_only_one_unrevoked_access_token_per_ticket(): void
    {
        $ticket = Ticket::factory()->create();
        $service = app(TicketAccessService::class);
        $service->issue($ticket);

        try {
            DB::transaction(fn () => TicketAccessToken::query()->forceCreate([
                'ticket_id' => $ticket->id,
                'token_hash' => hash('sha256', random_bytes(32)),
                'expires_at' => now('UTC')->addDays(90),
            ]));
            $this->fail('A second unrevoked link should violate the partial unique index.');
        } catch (QueryException) {
            $this->assertSame(1, TicketAccessToken::query()->where('ticket_id', $ticket->id)->whereNull('revoked_at')->count());
        }
    }

    public function test_access_token_hash_is_hidden_and_cannot_be_mass_assigned(): void
    {
        $ticket = Ticket::factory()->create();
        $rawToken = app(TicketAccessService::class)->issue($ticket);
        $accessToken = TicketAccessToken::query()->firstOrFail();
        $untrusted = new TicketAccessToken;
        $untrusted->fill(['token_hash' => hash('sha256', $rawToken)]);

        $this->assertNull($untrusted->token_hash);
        $this->assertArrayNotHasKey('token_hash', $accessToken->toArray());
        $this->assertNotSame($rawToken, $accessToken->token_hash);
    }

    public function test_public_submission_and_token_confirmation_are_throttled(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.88']);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('public-tickets.store'), [])->assertSessionHasErrors();
        }
        $this->post(route('public-tickets.store'), [])->assertTooManyRequests();

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.89']);
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->post(route('ticket.access.confirm.store', ['token' => str_repeat(dechex($attempt), 64)]))->assertNotFound();
        }
        $this->post(route('ticket.access.confirm.store', ['token' => str_repeat('f', 64)]))->assertTooManyRequests();
    }

    private function publicPayload(Department $department, string $submissionKey): array
    {
        return [
            'customer_name' => 'Taylor Customer',
            'subject' => 'Water meter inspection',
            'customer_description' => 'A broken water meter needs inspection.',
            'category' => 'complaint',
            'priority' => 'critical',
            'customer_selected_department_id' => $department->id,
            'customer_email' => 'taylor@example.test',
            'privacy_acknowledged' => '1',
            'submission_key' => $submissionKey,
        ];
    }

    private function staffPayload(Department $department): array
    {
        return [
            'customer_name' => 'Encoded Customer',
            'subject' => 'Recorded service request',
            'customer_description' => 'Customer asked for a service inspection.',
            'category' => 'request',
            'priority' => 'high',
            'customer_selected_department_id' => $department->id,
            'customer_phone' => '+63 912 345 6789',
        ];
    }

    private function eligibleDepartment(): Department
    {
        return $this->nonCrDepartment();
    }

    private function nonCrDepartment(): Department
    {
        return Department::availableForStaffAssignment()->where('is_customer_relations', false)->first()
            ?? Department::create(['name' => 'Ticket Intake Department', 'code' => 'TID']);
    }

    private function anotherDepartment(Department $department): Department
    {
        return Department::availableForStaffAssignment()->where('id', '<>', $department->id)->first()
            ?? Department::create(['name' => 'Ticket Intake Other', 'code' => 'TIO']);
    }

    private function staff(StaffRole $role, ?Department $department = null): User
    {
        $this->userSequence++;

        return User::create([
            'employee_id' => 'TICKET-EMP-'.$this->userSequence,
            'name' => 'Ticket Staff '.$this->userSequence,
            'username' => 'ticket-staff-'.$this->userSequence,
            'email' => 'ticket-staff-'.$this->userSequence.'@example.test',
            'password' => 'safe-password',
            'role' => $role,
            'department_id' => $role === StaffRole::SuperAdmin ? null : $department?->id,
            'is_active' => true,
        ]);
    }
}
