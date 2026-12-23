<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\CommunicationsMessage;
use App\Models\CustomerRelationsPermissionGrant;
use App\Models\Department;
use App\Models\SystemHistoryEvent;
use App\Models\User;
use App\Services\SystemNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Tests\TestCase;

class CommunicationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_publish_org_announcement_and_recipients_acknowledge(): void
    {
        $super = $this->staff(StaffRole::SuperAdmin);
        $recipient = $this->staff(StaffRole::Cr);
        $this->actingAs($super)->post(route('communications.store'), ['category' => 'announcement', 'subject' => 'Safety update', 'body' => 'Please review this update.', 'audience_type' => 'organization', 'requires_acknowledgment' => 1])->assertRedirect();
        $message = CommunicationsMessage::firstOrFail();
        $this->assertDatabaseHas('communication_recipients', ['communication_message_id' => $message->id, 'user_id' => $recipient->id]);
        $this->actingAs($recipient)->get(route('communications.show', $message))->assertOk()->assertSee('Safety update');
        $this->post(route('communications.acknowledge', $message))->assertRedirect();
        $this->assertDatabaseHas('communication_recipients', ['communication_message_id' => $message->id, 'user_id' => $recipient->id]);
        $this->assertNotNull($message->recipients()->where('user_id', $recipient->id)->first()->fresh()->acknowledged_at);
    }

    public function test_admin_is_limited_to_department_and_unauthorized_recipient_cannot_view(): void
    {
        $department = Department::customerRelations();
        $other = Department::create(['name' => 'Loans', 'code' => 'LOANS']);
        $admin = $this->staff(StaffRole::Admin, ['department_id' => $department->id]);
        $inDept = $this->staff(StaffRole::DepartmentStaff, ['department_id' => $department->id]);
        $outside = $this->staff(StaffRole::DepartmentStaff, ['department_id' => $other->id]);
        $this->actingAs($admin)->post(route('communications.store'), ['category' => 'memo', 'subject' => 'Dept memo', 'body' => 'Department only.', 'audience_type' => 'individual', 'user_ids' => [$inDept->id]])->assertRedirect();
        $message = CommunicationsMessage::firstOrFail();
        $this->post(route('communications.store'), ['category' => 'memo', 'subject' => 'Bad target', 'body' => 'Unauthorized.', 'audience_type' => 'individual', 'user_ids' => [$outside->id]])->assertForbidden();
        $this->actingAs($outside)->get(route('communications.show', $message))->assertNotFound();
    }

    public function test_cr_and_department_staff_require_an_active_communications_grant(): void
    {
        $cr = $this->staff(StaffRole::Cr);
        $dept = $this->staff(StaffRole::DepartmentStaff);
        $this->actingAs($cr)->get(route('communications.create'))->assertForbidden();
        $this->actingAs($dept)->get(route('communications.create'))->assertForbidden();
        $grantor = $this->staff(StaffRole::SuperAdmin);
        foreach ([$cr, $dept] as $u) {
            CustomerRelationsPermissionGrant::create(['user_id' => $u->id, 'department_id' => $u->department_id, 'scope' => 'communications_send', 'granted_by' => $grantor->id, 'grant_reason' => 'Authorized communications publishing scope.', 'granted_at' => now(), 'status' => 'active']);
        }
        $this->actingAs($dept)->get(route('communications.create'))->assertOk();
        $this->post(route('communications.store'), ['category' => 'announcement', 'subject' => 'Team note', 'body' => 'Approved team message.', 'audience_type' => 'department', 'department_ids' => [$dept->department_id]])->assertRedirect();
    }

    public function test_thirty_day_active_period_moves_to_history_and_command_is_idempotent(): void
    {
        Carbon::setTestNow('2027-01-01 12:00:00 UTC');
        $super = $this->staff(StaffRole::SuperAdmin);
        $recipient = $this->staff(StaffRole::Cr);
        $this->actingAs($super)->post(route('communications.store'), ['category' => 'memo', 'subject' => 'Retained memo', 'body' => 'Original immutable content', 'audience_type' => 'individual', 'user_ids' => [$recipient->id], 'requires_acknowledgment' => 1])->assertRedirect();
        $message = CommunicationsMessage::firstOrFail();
        $entry = $message->recipients()->firstOrFail();
        $this->actingAs($recipient)->get(route('communications.index'))->assertOk()->assertSee('Retained memo');
        $this->assertFalse($message->active_until->isPast());
        $entry->forceFill(['acknowledged_at' => now('UTC'), 'read_at' => now('UTC')])->save();
        Carbon::setTestNow('2027-01-31 12:00:01 UTC');
        $this->actingAs($recipient)->get(route('communications.index'))->assertOk()->assertDontSee('Retained memo');
        $this->get(route('communications.history'))->assertOk()->assertSee('Retained memo')->assertSee('Original immutable content');
        $this->get(route('communications.history.show', $message))->assertOk()->assertSee('Asia/Manila')->assertSee('Acknowledged');
        Artisan::call('communications:archive-expired');
        Artisan::call('communications:archive-expired');
        $this->assertSame(1, SystemHistoryEvent::where('event_type', 'communications.archived')->where('source_id', (string) $message->id)->count());
        $this->assertSame('Original immutable content', $message->fresh()->body);
        $this->assertSame('Retained memo', $message->fresh()->subject);
        $this->assertSame($super->name, $message->fresh()->sender_snapshot['name']);
        $this->assertSame($recipient->name, $entry->fresh()->recipient_snapshot['name']);
        $this->assertSame($recipient->name, $message->fresh()->audience_snapshot[0]['name']);
        $this->assertSame($recipient->id, $entry->fresh()->user_id);
        $this->assertNotNull($entry->fresh()->acknowledged_at);
        $this->assertNotNull($entry->fresh()->read_at);
        $this->assertDatabaseHas('communication_recipients', ['id' => $entry->id]);
        $this->actingAs($recipient)->get(route('communications.index'))->assertOk()->assertDontSee('Retained memo');
        try {
            $message->fresh()->update(['active_until' => now()->addDays(30)]);
            $this->fail('Published content and lifecycle timestamps are immutable.');
        } catch (\LogicException) {
        }
        Carbon::setTestNow();
    }

    public function test_future_communications_are_not_archived_and_history_recipient_can_open_expired_item(): void
    {
        $super = $this->staff(StaffRole::SuperAdmin);
        $recipient = $this->staff(StaffRole::Cr);
        $this->actingAs($super)->post(route('communications.store'), ['category' => 'announcement', 'subject' => 'Future item', 'body' => 'Future record', 'audience_type' => 'individual', 'user_ids' => [$recipient->id]])->assertRedirect();
        $message = CommunicationsMessage::firstOrFail();
        DB::table('communications_messages')->where('id', $message->id)->update(['published_at' => now()->addDay(), 'active_until' => now()->addDays(31)]);
        Artisan::call('communications:archive-expired');
        $this->assertSame(0, SystemHistoryEvent::where('event_type', 'communications.archived')->count());
        DB::table('communications_messages')->where('id', $message->id)->update(['published_at' => now()->subDays(31), 'active_until' => now()->subDay()]);
        $this->actingAs($recipient)->get(route('communications.show', $message))->assertOk()->assertSee('Future item');
    }

    public function test_notification_access_is_recipient_checked_and_read_state_is_independent(): void
    {
        $super = $this->staff(StaffRole::SuperAdmin);
        $recipient = $this->staff(StaffRole::Cr);
        $other = $this->staff(StaffRole::DepartmentStaff);
        $this->actingAs($super)->post(route('communications.store'), ['category' => 'memo', 'subject' => 'Access test', 'body' => 'Notification content', 'audience_type' => 'individual', 'user_ids' => [$recipient->id], 'requires_acknowledgment' => 1])->assertRedirect();
        $message = CommunicationsMessage::firstOrFail();
        $notice = $recipient->notifications()->firstOrFail();
        $this->actingAs($other)->get(route('communications.show', $message))->assertNotFound();
        $this->actingAs($other)->get(route('communications.notification', $notice->id))->assertNotFound();
        $this->actingAs($recipient)->get(route('communications.show', $message))->assertOk();
        $entry = $message->recipients()->where('user_id', $recipient->id)->firstOrFail()->fresh();
        $this->assertNotNull($entry->read_at);
        $this->assertNull($entry->acknowledged_at);
        $this->assertNull($notice->fresh()->read_at);
        $this->get(route('communications.notification', $notice->id))->assertRedirect(route('communications.show', $message));
        $this->assertNotNull($notice->fresh()->read_at);
        $this->assertNull($entry->fresh()->acknowledged_at);
        $this->post(route('communications.acknowledge', $message))->assertRedirect();
        $first = $entry->fresh()->acknowledged_at;
        $this->post(route('communications.acknowledge', $message))->assertRedirect();
        $this->assertEquals($first, $entry->fresh()->acknowledged_at);
    }

    public function test_sender_reporting_is_private_and_non_ack_items_remain_not_required(): void
    {
        $super = $this->staff(StaffRole::SuperAdmin);
        $recipient = $this->staff(StaffRole::Cr);
        $other = $this->staff(StaffRole::Admin);
        $this->actingAs($super)->post(route('communications.store'), ['category' => 'announcement', 'subject' => 'No acknowledgment', 'body' => 'FYI', 'audience_type' => 'individual', 'user_ids' => [$recipient->id]])->assertRedirect();
        $message = CommunicationsMessage::firstOrFail();
        $this->actingAs($other)->get(route('communications.sent', $message))->assertNotFound();
        $this->actingAs($super)->get(route('communications.sent', $message))->assertOk()->assertSee('Not required');
        $this->actingAs($recipient)->post(route('communications.acknowledge', $message))->assertNotFound();
    }

    public function test_deactivated_sender_and_revoked_grant_cannot_publish(): void
    {
        $staff = $this->staff(StaffRole::DepartmentStaff);
        $recipient = $this->staff(StaffRole::DepartmentStaff);
        $sa = $this->staff(StaffRole::SuperAdmin);
        $grant = CustomerRelationsPermissionGrant::create(['user_id' => $staff->id, 'department_id' => $staff->department_id, 'scope' => 'communications_send', 'granted_by' => $sa->id, 'grant_reason' => 'Temporary authorized communications access.', 'granted_at' => now(), 'status' => 'revoked', 'revoked_by' => $sa->id, 'revocation_reason' => 'Permission revoked for testing.', 'revoked_at' => now()]);
        $this->actingAs($staff)->post(route('communications.store'), ['category' => 'memo', 'subject' => 'Denied', 'body' => 'No access', 'audience_type' => 'individual', 'user_ids' => [$recipient->id]])->assertForbidden();
        $staff->update(['is_active' => false]);
        $this->actingAs($staff)->get(route('communications.index'))->assertRedirect(route('login'));
    }

    public function test_expired_active_grant_does_not_authorize_sending_and_deactivated_recipient_cannot_read(): void
    {
        $staff = $this->staff(StaffRole::DepartmentStaff);
        $recipient = $this->staff(StaffRole::DepartmentStaff);
        $sa = $this->staff(StaffRole::SuperAdmin);
        CustomerRelationsPermissionGrant::create(['user_id' => $staff->id, 'department_id' => $staff->department_id, 'scope' => 'communications_send', 'granted_by' => $sa->id, 'grant_reason' => 'Time-limited communications authorization.', 'granted_at' => now()->subDays(10), 'status' => 'active', 'expires_at' => now()->subSecond()]);
        $this->actingAs($staff)->post(route('communications.store'), ['category' => 'memo', 'subject' => 'Expired', 'body' => 'No longer authorized', 'audience_type' => 'individual', 'user_ids' => [$recipient->id]])->assertForbidden();
        $this->assertDatabaseCount('communications_messages', 0);
        $this->actingAs($sa)->post(route('communications.store'), ['category' => 'memo', 'subject' => 'For recipient', 'body' => 'Preserved body', 'audience_type' => 'individual', 'user_ids' => [$recipient->id]])->assertRedirect();
        $message = CommunicationsMessage::latest('id')->firstOrFail();
        $recipient->update(['is_active' => false]);
        $this->actingAs($recipient)->get(route('communications.show', $message))->assertRedirect(route('login'));
    }

    public function test_super_admin_can_target_departments_and_management_and_archive_schedule_is_registered(): void
    {
        $super = $this->staff(StaffRole::SuperAdmin);
        $admin = $this->staff(StaffRole::Admin);
        $dept = Department::customerRelations();
        foreach ([['department', ['department_ids' => [$dept->id]]], ['management', []]] as [$audience,$extra]) {
            $this->actingAs($super)->post(route('communications.store'), array_merge(['category' => 'memo', 'subject' => 'Target '.$audience, 'body' => 'Targeted content', 'audience_type' => $audience], $extra))->assertRedirect();
        }
        $this->assertDatabaseHas('communication_recipients', ['user_id' => $admin->id]);
        $events = Schedule::events();
        $this->assertTrue(collect($events)->contains(fn ($event) => str_contains($event->command ?? '', 'communications:archive-expired')));
    }

    public function test_database_timestamp_is_utc_and_display_uses_manila_time(): void
    {
        Carbon::setTestNow('2027-03-01 00:00:00 UTC');
        $super = $this->staff(StaffRole::SuperAdmin);
        $recipient = $this->staff(StaffRole::Cr);
        $this->actingAs($super)->post(route('communications.store'), ['category' => 'announcement', 'subject' => 'Timezone check', 'body' => 'Timestamps', 'audience_type' => 'individual', 'user_ids' => [$recipient->id]])->assertRedirect();
        $message = CommunicationsMessage::firstOrFail();
        $this->assertSame('2027-03-01 00:00:00', $message->published_at->utc()->format('Y-m-d H:i:s'));
        $this->actingAs($recipient)->get(route('communications.show', $message))->assertOk()->assertSee('Mar 1, 2027 8:00 AM');
        Carbon::setTestNow();
    }

    public function test_warning_category_uses_separate_grant_scope_and_acknowledgment(): void
    {
        $sender = $this->staff(StaffRole::DepartmentStaff);
        $recipient = $this->staff(StaffRole::DepartmentStaff);
        $sa = $this->staff(StaffRole::SuperAdmin);
        CustomerRelationsPermissionGrant::create(['user_id' => $sender->id, 'department_id' => $sender->department_id, 'scope' => 'warnings_send', 'granted_by' => $sa->id, 'grant_reason' => 'Authorized to issue operational warnings.', 'granted_at' => now(), 'status' => 'active']);
        $this->actingAs($sender)->post(route('communications.store'), ['category' => 'warning', 'severity' => 'high', 'subject' => 'Safety warning', 'body' => 'Observe the safety procedure.', 'audience_type' => 'individual', 'user_ids' => [$recipient->id], 'requires_acknowledgment' => 1])->assertRedirect();
        $warning = CommunicationsMessage::firstOrFail();
        $this->assertSame('warning', $warning->category);
        $this->assertSame('high', $warning->severity);
        $this->actingAs($recipient)->get(route('communications.show', $warning))->assertOk()->assertSee('Safety warning')->assertSee('Severity: high');
        $this->post(route('communications.acknowledge', $warning))->assertRedirect();
        $this->assertNotNull($warning->recipients()->where('user_id', $recipient->id)->first()->acknowledged_at);
        $this->assertSame(1, $recipient->notifications()->where('data->communication_message_id', $warning->id)->count());
    }

    public function test_internal_notifications_expire_but_operational_notifications_follow_completion(): void
    {
        Carbon::setTestNow('2027-04-01 00:00:00 UTC');
        $super = $this->staff(StaffRole::SuperAdmin);
        app(SystemNotificationService::class)->internal($super, 'Governance update', 'Internal detail');
        app(SystemNotificationService::class)->operational($super, 'submission.created', 77, 'New submission');
        app(SystemNotificationService::class)->operational($super, 'submission.created', 78, 'Other submission');
        Carbon::setTestNow('2027-05-20 00:00:00 UTC');
        $this->actingAs($super)->get(route('communications.index'))->assertOk()->assertSee('New submission')->assertSee('Other submission')->assertDontSee('Governance update')->assertSee('View expired internal notifications');
        $this->get(route('communications.history', ['category' => 'internal_notification']))->assertOk()->assertSee('Governance update')->assertDontSee('New submission');
        $operational = $super->notifications()->where('data->lifecycle', 'operational')->firstOrFail();
        $this->assertSame('operational', $operational->data['lifecycle']);
        $this->assertSame(1, app(SystemNotificationService::class)->completeOperationalEvent('submission.created', 77));
        $this->assertSame(1, app(SystemNotificationService::class)->completeOperationalEvent('submission.created', 77));
        $this->assertNotNull($super->notifications()->find($operational->id)->data['completed_at']);
        $other = $super->notifications()->where('data->event_id', '78')->firstOrFail();
        $this->assertNull($other->data['completed_at']);
        $this->actingAs($super)->get(route('communications.index'))->assertOk()->assertDontSee('New submission')->assertSee('Other submission');
        $this->get(route('communications.history'))->assertOk()->assertDontSee('New submission')->assertDontSee('Other submission');
        $this->assertSame(1, $super->notifications()->get()->filter(fn ($n) => app(SystemNotificationService::class)->isActive($n))->count());
        Carbon::setTestNow();
    }

    public function test_warning_grant_scope_expiration_and_admin_department_boundary_are_enforced(): void
    {
        $sa = $this->staff(StaffRole::SuperAdmin);
        $dept = Department::customerRelations();
        $otherDept = Department::create(['name' => 'Other Department', 'code' => 'OTHER']);
        $admin = $this->staff(StaffRole::Admin, ['department_id' => $dept->id]);
        $outside = $this->staff(StaffRole::DepartmentStaff, ['department_id' => $otherDept->id]);
        $cr = $this->staff(StaffRole::Cr, ['department_id' => $dept->id]);
        $this->actingAs($cr)->post(route('communications.store'), ['category' => 'warning', 'severity' => 'moderate', 'subject' => 'No grant', 'body' => 'Should be denied.', 'audience_type' => 'individual', 'user_ids' => [$admin->id]])->assertForbidden();
        $this->actingAs($admin)->post(route('communications.store'), ['category' => 'warning', 'severity' => 'critical', 'subject' => 'Cross department', 'body' => 'Should be denied.', 'audience_type' => 'individual', 'user_ids' => [$outside->id]])->assertForbidden();
        $writer = $this->staff(StaffRole::DepartmentStaff, ['department_id' => $dept->id]);
        CustomerRelationsPermissionGrant::create(['user_id' => $writer->id, 'department_id' => $dept->id, 'scope' => 'communications_send', 'granted_by' => $sa->id, 'grant_reason' => 'General communications only.', 'granted_at' => now(), 'status' => 'active']);
        $this->actingAs($writer)->post(route('communications.store'), ['category' => 'warning', 'severity' => 'low', 'subject' => 'Expired grant', 'body' => 'Should be denied.', 'audience_type' => 'individual', 'user_ids' => [$admin->id]])->assertForbidden();
        $grant = CustomerRelationsPermissionGrant::create(['user_id' => $writer->id, 'department_id' => $dept->id, 'scope' => 'warnings_send', 'granted_by' => $sa->id, 'grant_reason' => 'Expired warning authorization.', 'granted_at' => now()->subDay(), 'status' => 'active', 'expires_at' => now()->subSecond()]);
        $this->actingAs($writer)->post(route('communications.store'), ['category' => 'warning', 'severity' => 'low', 'subject' => 'Expired warning grant', 'body' => 'Should be denied.', 'audience_type' => 'individual', 'user_ids' => [$admin->id]])->assertForbidden();
        $grant->update(['status' => 'revoked', 'revoked_by' => $sa->id, 'revocation_reason' => 'Revoked warning authorization.', 'revoked_at' => now(), 'expires_at' => now()->addDay()]);
        $this->actingAs($writer)->post(route('communications.store'), ['category' => 'warning', 'severity' => 'low', 'subject' => 'Revoked warning grant', 'body' => 'Should be denied.', 'audience_type' => 'individual', 'user_ids' => [$admin->id]])->assertForbidden();
        $writer->update(['is_active' => false]);
        $this->actingAs($writer)->post(route('communications.store'), ['category' => 'warning', 'severity' => 'low', 'subject' => 'Inactive sender', 'body' => 'Should be denied.', 'audience_type' => 'individual', 'user_ids' => [$admin->id]])->assertRedirect(route('login'));
        $this->assertDatabaseCount('communications_messages', 0);
        $this->actingAs($sa)->post(route('communications.store'), ['category' => 'warning', 'severity' => 'invalid', 'subject' => 'Invalid severity', 'body' => 'Invalid enum.', 'audience_type' => 'management'])->assertSessionHasErrors('severity');
        $this->actingAs($sa)->post(route('communications.store'), ['category' => 'warning', 'severity' => 'critical', 'subject' => 'Organization warning', 'body' => 'All eligible staff.', 'audience_type' => 'organization'])->assertRedirect();
        $this->assertDatabaseHas('communications_messages', ['category' => 'warning', 'audience_type' => 'organization', 'severity' => 'critical']);
    }

    public function test_notification_destination_and_ownership_are_rechecked_on_open(): void
    {
        $sa = $this->staff(StaffRole::SuperAdmin);
        $recipient = $this->staff(StaffRole::Cr);
        $other = $this->staff(StaffRole::Cr);
        app(SystemNotificationService::class)->internal($recipient, 'Private notice', 'Internal body');
        $notice = $recipient->notifications()->firstOrFail();
        $this->actingAs($other)->get(route('communications.notification', $notice->id))->assertNotFound();
        DB::table('notifications')->where('id', $notice->id)->update(['data' => json_encode(array_merge($notice->data, ['destination' => 'pending-events.index']))]);
        $this->actingAs($recipient)->get(route('communications.notification', $notice->id))->assertForbidden();
        $this->assertNull($notice->fresh()->read_at);
        $this->actingAs($recipient)->get(route('communications.index'))->assertOk()->assertSee('System notifications, 1 unread')->assertSee('system-notifications');
        $recipient->update(['is_active' => false]);
        $this->actingAs($recipient)->get(route('communications.index'))->assertRedirect(route('login'));
        $this->get(route('communications.notification', $notice->id))->assertRedirect(route('login'));
    }

    public function test_communication_history_search_filters_and_detail_recheck_recipient_access(): void
    {
        $sa = $this->staff(StaffRole::SuperAdmin);
        $recipient = $this->staff(StaffRole::Cr);
        $outsider = $this->staff(StaffRole::DepartmentStaff, ['department_id' => Department::create(['name' => 'History Other', 'code' => 'HIST'])->id]);
        $this->actingAs($sa)->post(route('communications.store'), ['category' => 'memo', 'subject' => 'Retained private memo', 'body' => 'Historical body that stays intact.', 'audience_type' => 'individual', 'user_ids' => [$recipient->id]])->assertRedirect();
        $message = CommunicationsMessage::firstOrFail();
        $row = $message->recipients()->firstOrFail();
        $row->forceFill(['read_at' => now('UTC')->subDays(40), 'acknowledged_at' => now('UTC')->subDays(39)])->save();
        DB::table('communications_messages')->where('id', $message->id)->update(['active_until' => now('UTC')->subDay()]);
        Artisan::call('communications:archive-expired');
        $this->actingAs($recipient)->get(route('communications.history', ['search' => 'Retained private memo', 'category' => 'memo']))->assertOk()->assertSee('Retained private memo')->assertSee('Historical · expired');
        $this->get(route('communications.history', ['category' => 'private_chat']))->assertRedirect();
        $this->get(route('communications.history', ['from' => '2027-03-02', 'to' => '2027-03-01']))->assertRedirect();
        $this->get(route('communications.history.show', $message))->assertOk()->assertSee('Historical body that stays intact.')->assertSee('Your recipient record')->assertDontSee($outsider->name);
        $this->actingAs($outsider)->get(route('communications.history', ['search' => 'Retained private memo']))->assertOk()->assertSee('No archived communications match these filters.')->assertDontSee(route('communications.history.show', $message))->assertViewHas('messages', fn ($page) => $page->total() === 0);
        $this->actingAs($recipient)->get(route('communications.history', ['from' => '2099-01-01']))->assertOk()->assertViewHas('messages', fn ($page) => $page->total() === 0);
        $this->actingAs($outsider)->get(route('communications.history.show', $message))->assertNotFound();
        $this->actingAs($sa)->get(route('communications.history.show', $message))->assertOk()->assertSee($recipient->name)->assertSee('Recipient delivery and status');
        $this->assertNotNull($row->fresh()->read_at);
        $this->assertNotNull($row->fresh()->acknowledged_at);
        $this->assertDatabaseHas('system_history_events', ['event_type' => 'communications.archived', 'source_id' => (string) $message->id]);
    }

    public function test_expired_internal_notification_history_is_recipient_only_and_operational_history_stays_separate(): void
    {
        Carbon::setTestNow('2027-06-01 00:00:00 UTC');
        $sa = $this->staff(StaffRole::SuperAdmin);
        $recipient = $this->staff(StaffRole::Cr);
        $other = $this->staff(StaffRole::Cr);
        $service = app(SystemNotificationService::class);
        $service->internal($recipient, 'Expired private management notice', 'Private historical notification body.');
        $service->internal($other, 'Other recipient notice', 'Do not disclose this body.');
        $service->operational($recipient, 'event.completed', 420, 'Completed event notice');
        Carbon::setTestNow('2027-07-02 00:00:00 UTC');
        $item = $recipient->notifications()->where('data->subject', 'Expired private management notice')->firstOrFail();
        $this->actingAs($recipient)->get(route('communications.index'))->assertOk()->assertDontSee('Expired private management notice');
        $this->get(route('communications.history', ['category' => 'internal_notification']))->assertOk()->assertSee('Expired private management notice')->assertDontSee('Completed event notice');
        $this->get(route('communications.history.notifications.show', $item->id))->assertOk()->assertSee('Private historical notification body.');
        $this->actingAs($other)->get(route('communications.history.notifications.show', $item->id))->assertNotFound();
        $recipient->update(['is_active' => false]);
        $this->actingAs($recipient)->get(route('communications.history'))->assertRedirect(route('login'));
        $this->get(route('communications.history.notifications.show', $item->id))->assertRedirect(route('login'));
        Carbon::setTestNow();
    }

    public function test_history_keeps_private_chat_oversight_out_of_ordinary_staff_history(): void
    {
        $admin = $this->staff(StaffRole::Admin);
        $sa = $this->staff(StaffRole::SuperAdmin);
        $adminHistory = $this->actingAs($admin)->get(route('communications.history'))->assertOk()->assertSee('Communications sections')->assertSee(route('private-chat.index'))->assertDontSee(route('private-chat-oversight.index'));
        $this->assertSame(1, preg_match('/<nav aria-label="Communications sections".*?<\/nav>/s', $adminHistory->getContent(), $adminNavigation));
        $this->assertStringNotContainsString('Chat Oversight', $adminNavigation[0]);
        $this->get(route('private-chat-oversight.index'))->assertForbidden();
        $superHistory = $this->actingAs($sa)->get(route('communications.history'))->assertOk()->assertSee('Communications sections')->assertSee(route('private-chat-oversight.index'));
        $this->assertSame(1, preg_match('/<nav aria-label="Communications sections".*?<\/nav>/s', $superHistory->getContent(), $superNavigation));
        $this->assertStringContainsString('Chat Oversight', $superNavigation[0]);
    }

    public function test_each_staff_role_only_sees_historical_categories_assigned_to_that_account(): void
    {
        $sa = $this->staff(StaffRole::SuperAdmin);
        $cr = $this->staff(StaffRole::Cr);
        $admin = $this->staff(StaffRole::Admin);
        $departmentStaff = $this->staff(StaffRole::DepartmentStaff);
        $targets = [[$cr, 'announcement'], [$admin, 'memo'], [$departmentStaff, 'warning']];
        $created = [];
        foreach ($targets as [$target,$category]) {
            $payload = ['category' => $category, 'subject' => 'Role history '.$category, 'body' => 'Preserved '.$category.' body', 'audience_type' => 'individual', 'user_ids' => [$target->id]];
            if ($category === 'warning') {
                $payload['severity'] = 'moderate';
            }
            $this->actingAs($sa)->post(route('communications.store'), $payload)->assertRedirect();
            $message = CommunicationsMessage::latest('id')->firstOrFail();
            DB::table('communications_messages')->where('id', $message->id)->update(['active_until' => now('UTC')->subSecond()]);
            $created[$target->id] = $message;
        }
        Artisan::call('communications:archive-expired');
        foreach ($targets as [$target,$category]) {
            $message = $created[$target->id];
            $this->actingAs($target)->get(route('communications.history', ['category' => $category]))->assertOk()->assertSee('Role history '.$category);
            $this->get(route('communications.history.show', $message))->assertOk()->assertSee('Preserved '.$category.' body');
        }
        $outsider = $this->staff(StaffRole::DepartmentStaff, ['department_id' => Department::create(['name' => 'Unrelated history department', 'code' => 'UHD'])->id]);
        $nonRecipientAdmin = $this->staff(StaffRole::Admin);
        $this->actingAs($outsider)->get(route('communications.history', ['search' => 'Role history']))->assertOk()->assertSee('No archived communications match these filters.')->assertDontSee(route('communications.history.show', $created[$cr->id]));
        $this->get(route('communications.history.show', $created[$admin->id]))->assertNotFound();
        $this->actingAs($nonRecipientAdmin)->get(route('communications.history', ['search' => 'Role history']))->assertOk()->assertSee('No archived communications match these filters.')->assertViewHas('messages', fn ($page) => $page->total() === 0);
        $this->get(route('communications.history.show', $created[$cr->id]))->assertNotFound();
        $this->actingAs($sa)->get(route('communications.history', ['search' => 'Role history']))->assertOk()->assertSee('Role history announcement')->assertSee('Role history memo')->assertSee('Role history warning');
        $departmentStaff->update(['is_active' => false]);
        $this->actingAs($departmentStaff)->get(route('communications.history.show', $created[$departmentStaff->id]))->assertRedirect(route('login'));
    }

    private function staff(StaffRole $role, array $extra = []): User
    {
        static $i = 0;
        $i++;

        return User::create(array_merge(['employee_id' => 'COM-'.$i, 'name' => 'Comms '.$i, 'username' => 'comms'.$i, 'email' => 'comms'.$i.'@example.test', 'password' => 'safe-password', 'role' => $role, 'department_id' => $role === StaffRole::SuperAdmin ? null : Department::customerRelations()->id, 'is_active' => true], $extra));
    }
}
