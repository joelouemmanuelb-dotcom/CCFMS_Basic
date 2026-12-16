<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\AdminMessage;
use App\Models\SystemHistoryEvent;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminMessagingTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_admins_and_super_admins_can_send_private_messages_and_recipients_get_receipts(): void
    {
        $sender = $this->staff(StaffRole::Admin);
        $recipient = $this->staff(StaffRole::SuperAdmin);
        $this->actingAs($sender)->post(route('admin-messages.store'), [
            'subject' => 'Operations update', 'body' => 'Please review the attached operational update.',
            'priority' => 'high', 'requires_acknowledgment' => '1', 'recipients' => [$recipient->id],
        ])->assertRedirect()->assertSessionHas('status');

        $record = AdminMessage::query()->firstOrFail();
        $this->assertSame($sender->id, $record->sender_id);
        $this->assertDatabaseHas('admin_message_recipients', ['admin_message_id' => $record->id, 'user_id' => $recipient->id, 'read_at' => null]);
        $this->assertDatabaseHas('system_history_events', ['event_type' => 'message.created', 'source_type' => 'admin_message', 'source_id' => (string) $record->id]);
        $this->assertDatabaseHas('system_history_events', ['event_type' => 'message.recipient_assigned', 'subject_user_id' => $recipient->id]);
        $messageEvent = SystemHistoryEvent::where('event_type', 'message.created')->firstOrFail();
        $this->assertArrayNotHasKey('body', $messageEvent->details);
        $this->assertArrayNotHasKey('subject', $messageEvent->details);

        $this->actingAs($recipient)->get(route('admin-messages.show', $record))->assertOk()->assertSee('Please review the attached operational update.');
        $this->assertDatabaseMissing('admin_message_recipients', ['admin_message_id' => $record->id, 'user_id' => $recipient->id, 'read_at' => null]);
        $this->assertDatabaseHas('system_history_events', ['event_type' => 'message.read', 'subject_user_id' => $recipient->id]);
        $this->post(route('admin-messages.acknowledge', $record))->assertRedirect();
        $this->assertDatabaseMissing('admin_message_recipients', ['admin_message_id' => $record->id, 'user_id' => $recipient->id, 'acknowledged_at' => null]);
        $this->assertDatabaseHas('system_history_events', ['event_type' => 'message.acknowledged', 'subject_user_id' => $recipient->id]);
        $this->patch(route('admin-messages.archive', $record))->assertRedirect(route('admin-messages.inbox'));
        $this->assertDatabaseHas('system_history_events', ['event_type' => 'message.archived', 'subject_user_id' => $recipient->id]);
        $this->get(route('admin-messages.inbox'))->assertDontSee('Operations update');
    }

    public function test_private_messages_are_not_visible_to_nonrecipients_or_other_roles(): void
    {
        $sender = $this->staff(StaffRole::Admin);
        $recipient = $this->staff(StaffRole::Admin);
        $otherAdmin = $this->staff(StaffRole::Admin);
        $cr = $this->staff(StaffRole::Cr);
        $this->actingAs($sender)->post(route('admin-messages.store'), [
            'subject' => 'Private note', 'body' => 'Confidential content.', 'priority' => 'normal', 'recipients' => [$recipient->id],
        ])->assertRedirect();
        $message = AdminMessage::query()->firstOrFail();

        $this->actingAs($otherAdmin)->get(route('admin-messages.show', $message))->assertNotFound();
        $this->actingAs($cr)->get(route('admin-messages.inbox'))->assertForbidden();
        $this->actingAs($recipient)->get(route('admin-messages.show', $message))->assertOk()->assertSee('Confidential content.');
    }

    private function staff(StaffRole $role): User
    {
        static $counter = 0;
        $counter++;

        return User::create([
            'employee_id' => 'MSG-'.$counter, 'name' => 'Message User '.$counter,
            'username' => 'message-user-'.$counter, 'email' => 'message'.$counter.'@example.test',
            'password' => 'safe-password', 'role' => $role, 'is_active' => true,
            'department_id' => $role === StaffRole::SuperAdmin ? null : Department::customerRelations()->id,
        ]);
    }
}
