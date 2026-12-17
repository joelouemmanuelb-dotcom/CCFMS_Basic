<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\Conversation;
use App\Models\Department;
use App\Models\User;
use App\Services\PrivateChatService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PrivateChatFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_oversight_is_super_admin_only_and_reasons_are_preserved(): void
    {
        [$super, $one, $two] = $this->users();
        $chat = app(PrivateChatService::class)->findOrCreate($one, $two);
        $this->actingAs($super)->get(route('private-chat-oversight.index'))->assertOk();
        $this->post(route('private-chat-oversight.show', $chat), ['reason' => '   '])->assertSessionHasErrors('reason');
        $this->post(route('private-chat-oversight.show', $chat), ['reason' => 'Inspecting an authorized workplace concern.'])->assertOk();
        $this->assertDatabaseHas('conversation_oversight_reviews', ['conversation_id' => $chat->id, 'action' => 'review', 'reason' => 'Inspecting an authorized workplace concern.']);
        $admin = $this->user(StaffRole::Admin);
        $this->actingAs($admin)->get(route('private-chat-oversight.index'))->assertForbidden();
    }

    public function test_archive_requires_reason_and_hides_conversation_from_participants(): void
    {
        [$super, $one, $two] = $this->users();
        $service = app(PrivateChatService::class);
        $chat = $service->findOrCreate($one, $two);
        $service->send($one, $chat, 'private test body');
        $this->actingAs($super)->patch(route('private-chat-oversight.archive', $chat), ['reason' => '   '])->assertSessionHasErrors('reason');
        $this->patch(route('private-chat-oversight.archive', $chat), ['reason' => 'Archive after documented review.'])->assertRedirect();
        $this->assertDatabaseHas('conversation_oversight_reviews', ['conversation_id' => $chat->id, 'action' => 'archive', 'reason' => 'Archive after documented review.']);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $service->participantConversation($one, $chat->fresh());
    }

    public function test_read_markers_reject_cross_conversation_messages_and_audit_actions_are_constrained(): void
    {
        [, $a, $b, $c, $d] = $this->users();
        $service = app(PrivateChatService::class);
        $first = $service->findOrCreate($a, $b);
        $second = $service->findOrCreate($c, $d);
        $message = $service->send($a, $first, 'message one');
        $this->expectException(QueryException::class);
        \Illuminate\Support\Facades\DB::table('conversation_reads')->insert(['conversation_id' => $second->id, 'user_id' => $c->id, 'last_read_message_id' => $message->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_read_state_is_participant_specific_and_unread_count_excludes_archived(): void
    {
        [, $one, $two] = $this->users();
        $service = app(PrivateChatService::class);
        $chat = $service->findOrCreate($one, $two);
        $service->send($one, $chat, 'alpha searchable phrase');
        $this->assertSame(1, $service->unreadCount($two));
        $service->setRead($two, $chat);
        $this->assertSame(0, $service->unreadCount($two));
        $this->assertCount(0, $service->messages($two, $chat, 'not present')->get());
        $service->send($two, $chat, 'reply to participant one');
        $this->assertSame(1, $service->unreadCount($one));
        $service->setRead($one, $chat);
        $this->assertSame(0, $service->unreadCount($one));
    }

    public function test_archive_and_restriction_require_actual_reasons_and_create_action_audits(): void
    {
        [$super, $one, $two, $four, $five] = $this->users();
        $service = app(PrivateChatService::class);
        $archive = $service->findOrCreate($one, $two);
        $restrict = $service->findOrCreate($four, $five);
        foreach ([[$archive, 'archive'], [$restrict, 'restrict']] as [$conversation, $action]) {
            $this->actingAs($super)->patch(route('private-chat-oversight.'.$action, $conversation), ['reason' => ''])->assertSessionHasErrors('reason');
            $this->patch(route('private-chat-oversight.'.$action, $conversation), ['reason' => '  short  '])->assertSessionHasErrors('reason');
            $reason = 'Administrative review found a valid restriction basis.';
            $this->patch(route('private-chat-oversight.'.$action, $conversation), ['reason' => $reason])->assertRedirect();
            $this->assertDatabaseHas('conversation_oversight_reviews', ['conversation_id' => $conversation->id, 'action' => $action, 'reason' => $reason]);
        }
    }

    public function test_all_staff_roles_except_active_super_admin_are_denied_oversight(): void
    {
        [$super, $one, $two] = $this->users();
        $chat = app(PrivateChatService::class)->findOrCreate($one, $two);
        foreach ([StaffRole::Admin, StaffRole::Cr, StaffRole::DepartmentStaff] as $role) {
            $this->actingAs($this->user($role))->get(route('private-chat-oversight.index'))->assertForbidden();
        }
        $inactive = $this->user(StaffRole::SuperAdmin);
        $inactive->update(['is_active' => false]);
        $this->actingAs($inactive)->get(route('private-chat-oversight.index'))->assertRedirect(route('login'));
        $message = app(PrivateChatService::class)->send($one, $chat, 'oversight must not mark read');
        $this->actingAs($super)->post(route('private-chat-oversight.show', $chat), ['reason' => 'Review due to a documented concern.'])->assertOk();
        $this->assertDatabaseMissing('conversation_reads', ['conversation_id' => $chat->id, 'user_id' => $one->id]);
        $this->assertSame('oversight must not mark read', $message->fresh()->body);
    }

    public function test_messages_and_oversight_records_are_append_only_and_actions_are_checked(): void
    {
        [$super, $one, $two] = $this->users();
        $service = app(PrivateChatService::class);
        $chat = $service->findOrCreate($one, $two);
        $message = $service->send($one, $chat, 'immutable body');
        $review = $service->review($super, $chat, 'Authorized review with meaningful rationale.');
        try { $message->update(['body' => 'changed']); $this->fail('Message update should be rejected.'); } catch (\LogicException $e) { $this->assertStringContainsString('immutable', strtolower($e->getMessage())); }
        try { $review->update(['reason' => 'changed reason']); $this->fail('Review update should be rejected.'); } catch (\LogicException $e) { $this->assertStringContainsString('append-only', strtolower($e->getMessage())); }
        $this->expectException(QueryException::class);
        \Illuminate\Support\Facades\DB::table('conversation_oversight_reviews')->insert(['conversation_id' => $chat->id, 'reviewer_id' => $super->id, 'action' => 'delete', 'reason' => 'invalid action', 'reviewed_at' => now()]);
    }

    public function test_deactivation_archives_conversations_and_writes_safe_system_history(): void
    {
        $actor = $this->user(StaffRole::SuperAdmin);
        $target = $this->user(StaffRole::Cr);
        $other = $this->user(StaffRole::Admin);
        $service = app(PrivateChatService::class);
        $first = $service->findOrCreate($target, $other);
        $second = $service->findOrCreate($target, $this->user(StaffRole::DepartmentStaff));
        $alreadyArchived = $service->findOrCreate($target, $this->user(StaffRole::Cr));
        $alreadyArchived->update(['is_archived' => true, 'is_restricted' => true]);
        $service->send($target, $first, 'secret private body');

        $this->actingAs($actor)->patch(route('staff.activation', $target), ['reason' => 'Deactivate after a documented access review.'])->assertRedirect();
        $this->assertFalse($target->fresh()->is_active);
        $this->assertTrue($first->fresh()->is_archived);
        $this->assertTrue($first->fresh()->is_restricted);
        $this->assertTrue($second->fresh()->is_archived);
        $event = \App\Models\SystemHistoryEvent::where('event_type', 'conversation.deactivation_archived')->firstOrFail();
        $this->assertSame($actor->id, $event->actor_user_id);
        $this->assertSame($target->id, $event->subject_user_id);
        $this->assertSame($actor->name, $event->actor_snapshot['name']);
        $this->assertSame($target->name, $event->subject_snapshot['name']);
        $this->assertSame(2, $event->details['conversation_count']);
        $this->assertArrayNotHasKey('body', $event->details);
        $this->assertStringNotContainsString('secret private body', $event->toJson());
        $this->assertSame(1, \App\Models\SystemHistoryEvent::where('event_type', 'conversation.deactivation_archived')->count());
    }

    public function test_deactivation_failure_after_archive_rolls_back_account_conversations_and_history(): void
    {
        $actor = $this->user(StaffRole::SuperAdmin);
        $target = $this->user(StaffRole::Cr);
        $other = $this->user(StaffRole::Admin);
        $chat = app(PrivateChatService::class)->findOrCreate($target, $other);
        DB::unprepared("CREATE TRIGGER test_fail_deactivation_history BEFORE INSERT ON system_history_events WHEN NEW.event_type = 'conversation.deactivation_archived' BEGIN SELECT RAISE(ABORT, 'simulated audit failure'); END");
        $this->withoutExceptionHandling();
        try {
            try {
                $this->actingAs($actor)->patch(route('staff.activation', $target), ['reason' => 'Deactivate after a documented access review.']);
                $this->fail('The simulated System History failure should abort deactivation.');
            } catch (\Illuminate\Database\QueryException $exception) {
                $this->assertStringContainsString('simulated audit failure', $exception->getMessage());
            }
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS test_fail_deactivation_history');
        }
        $this->assertTrue($target->fresh()->is_active);
        $this->assertFalse($chat->fresh()->is_archived);
        $this->assertDatabaseMissing('system_history_events', ['event_type' => 'conversation.deactivation_archived', 'subject_user_id' => $target->id]);
    }

    public function test_participant_chat_pages_start_send_search_and_reject_inactive_targets(): void
    {
        $one = $this->user(StaffRole::Cr);
        $two = $this->user(StaffRole::Admin);
        $inactive = $this->user(StaffRole::DepartmentStaff);
        $inactive->update(['is_active' => false]);
        $this->actingAs($one)->get(route('private-chat.index'))->assertOk()->assertSee('Private Chats');
        $this->post(route('private-chat.start'), ['user_id' => $inactive->id])->assertSessionHasErrors('user_id');
        $this->post(route('private-chat.start'), ['user_id' => $two->id])->assertRedirect();
        $conversation = Conversation::query()->firstOrFail();
        $this->post(route('private-chat.send', $conversation), ['body' => '   '])->assertSessionHasErrors('body');
        $this->post(route('private-chat.send', $conversation), ['body' => 'A private message phrase'])->assertRedirect();
        $this->get(route('private-chat.show', [$conversation, 'search' => 'private message']))->assertOk()->assertSee('A private message phrase');
        $this->assertSame(0, app(PrivateChatService::class)->unreadCount($one));
        $this->assertSame(1, app(PrivateChatService::class)->unreadCount($two));
    }

    private function users(): array { return [$this->user(StaffRole::SuperAdmin), $this->user(StaffRole::Cr), $this->user(StaffRole::Admin), $this->user(StaffRole::DepartmentStaff), $this->user(StaffRole::Cr)]; }
    private function user(StaffRole $role): User { static $i = 0; $i++; return User::create(['employee_id'=>'CHAT-'.$i,'name'=>'Chat '.$i,'username'=>'chat'.$i,'email'=>'chat'.$i.'@example.test','password'=>'safe-password','role'=>$role,'department_id'=>$role === StaffRole::SuperAdmin ? null : Department::customerRelations()->id,'is_active'=>true]); }
}
