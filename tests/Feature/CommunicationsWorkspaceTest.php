<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\AdminMessage;
use App\Models\AdminMessageRecipient;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommunicationsWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_active_staff_roles_have_only_one_communications_sidebar_destination(): void
    {
        foreach (StaffRole::cases() as $role) {
            $staff = $this->staff($role);
            $response = $this->actingAs($staff)->get(route('communications.index'))->assertOk();
            $sidebar = $this->sidebarFrom($response->getContent());

            $this->assertSame(1, substr_count($sidebar, 'href="'.route('communications.index').'"'));
            $this->assertStringContainsString('>Communications</span>', $sidebar);
            $this->assertStringNotContainsString(route('private-chat.index'), $sidebar);
            $this->assertStringNotContainsString(route('admin-messages.inbox'), $sidebar);
            $this->assertStringNotContainsString(route('private-chat-oversight.index'), $sidebar);
            $this->assertStringNotContainsString('>Private Chats</span>', $sidebar);
            $this->assertStringNotContainsString('>Messages</span>', $sidebar);
            $this->assertStringNotContainsString('>Chat Oversight</a>', $sidebar);
        }
    }

    public function test_workspace_sections_and_gate_protected_navigation_render_for_the_correct_roles(): void
    {
        $cr = $this->staff(StaffRole::Cr);
        $crResponse = $this->actingAs($cr)->get(route('communications.index', ['section' => 'warnings']))->assertOk();
        $crNavigation = $this->workspaceNavigationFrom($crResponse->getContent());
        $this->assertAnchorIsActive($crNavigation, 'section=warnings');
        foreach (['Overview / Inbox', 'Private Chats', 'Announcements and Memos', 'Warnings', 'System Notifications', 'Sent', 'Communication History'] as $label) {
            $this->assertStringContainsString($label, $crNavigation);
        }
        $this->assertStringNotContainsString('Administrative Messages', $crNavigation);
        $this->assertStringNotContainsString('Chat Oversight', $crNavigation);
        $this->get(route('admin-messages.inbox'))->assertForbidden();
        $this->get(route('private-chat-oversight.index'))->assertForbidden();

        $departmentStaffResponse = $this->actingAs($this->staff(StaffRole::DepartmentStaff))->get(route('communications.index'))->assertOk();
        $departmentStaffNavigation = $this->workspaceNavigationFrom($departmentStaffResponse->getContent());
        $this->assertStringNotContainsString('Administrative Messages', $departmentStaffNavigation);
        $this->assertStringNotContainsString('Chat Oversight', $departmentStaffNavigation);
        $this->get(route('admin-messages.inbox'))->assertForbidden();
        $this->get(route('private-chat-oversight.index'))->assertForbidden();

        $adminResponse = $this->actingAs($this->staff(StaffRole::Admin))->get(route('communications.index'))->assertOk();
        $adminNavigation = $this->workspaceNavigationFrom($adminResponse->getContent());
        $this->assertStringContainsString('Administrative Messages', $adminNavigation);
        $this->assertStringNotContainsString('Chat Oversight', $adminNavigation);

        $superResponse = $this->actingAs($this->staff(StaffRole::SuperAdmin))->get(route('communications.index'))->assertOk();
        $superNavigation = $this->workspaceNavigationFrom($superResponse->getContent());
        $this->assertStringContainsString('Administrative Messages', $superNavigation);
        $this->assertStringContainsString('Chat Oversight', $superNavigation);
        $this->get(route('private-chat-oversight.index'))->assertOk();
    }

    public function test_announcement_warning_and_notification_sections_use_the_existing_recipient_scopes(): void
    {
        $super = $this->staff(StaffRole::SuperAdmin);
        $recipient = $this->staff(StaffRole::Cr);

        $this->actingAs($super)->post(route('communications.store'), [
            'category' => 'memo', 'subject' => 'Workspace memo only', 'body' => 'Memo body for this recipient.',
            'audience_type' => 'individual', 'user_ids' => [$recipient->id],
        ])->assertRedirect();
        $this->post(route('communications.store'), [
            'category' => 'warning', 'severity' => 'moderate', 'subject' => 'Workspace warning only', 'body' => 'Warning body for this recipient.',
            'audience_type' => 'individual', 'user_ids' => [$recipient->id],
        ])->assertRedirect();

        $warningResponse = $this->actingAs($recipient)->get(route('communications.index', ['section' => 'warnings']))->assertOk();
        $warningResponse->assertSee('Workspace warning only')->assertDontSee('Workspace memo only');
        $this->assertAnchorIsActive($this->workspaceNavigationFrom($warningResponse->getContent()), 'section=warnings');

        $announcementResponse = $this->get(route('communications.index', ['section' => 'announcements']))->assertOk();
        $announcementResponse->assertSee('Workspace memo only')->assertDontSee('Workspace warning only');
        $this->assertAnchorIsActive($this->workspaceNavigationFrom($announcementResponse->getContent()), 'section=announcements');

        $notificationResponse = $this->get(route('communications.index', ['section' => 'notifications']))->assertOk();
        $notificationResponse->assertSee('Workspace memo only')->assertSee('Workspace warning only');
        $this->assertAnchorIsActive($this->workspaceNavigationFrom($notificationResponse->getContent()), 'section=notifications');
    }

    public function test_legacy_admin_message_and_private_chat_urls_render_inside_the_shared_workspace(): void
    {
        $admin = $this->staff(StaffRole::Admin);
        $adminInbox = $this->actingAs($admin)->get(route('admin-messages.inbox'))->assertOk();
        $adminInbox->assertSee('Communications sections')->assertSee('Administrative Messages sections');
        $this->assertAnchorIsActive($this->workspaceNavigationFrom($adminInbox->getContent()), 'admin-messages');
        $this->get(route('admin-messages.create'))->assertOk()->assertSee('Administrative Messages sections');
        $this->get(route('admin-messages.sent'))->assertOk()->assertSee('Administrative Messages sections');
        $this->get(route('communications.index', ['section' => 'sent']))->assertOk()->assertSee('Sent Communications');
        $this->get(route('communications.history'))->assertOk()->assertSee('Communication History');

        $other = $this->staff(StaffRole::Cr);
        $chatIndex = $this->actingAs($other)->get(route('private-chat.index'))->assertOk();
        $chatIndex->assertSee('Communications sections');
        $this->assertAnchorIsActive($this->workspaceNavigationFrom($chatIndex->getContent()), 'private-chat');
    }

    public function test_unread_indicator_is_user_scoped_and_admin_message_counts_follow_the_existing_gate(): void
    {
        $sender = $this->staff(StaffRole::Admin);
        $recipient = $this->staff(StaffRole::Admin);
        $message = AdminMessage::create([
            'sender_id' => $sender->id,
            'subject' => 'Private admin item',
            'body' => 'This body is not shown in the workspace indicator.',
            'priority' => 'normal',
            'is_announcement' => false,
            'requires_acknowledgment' => false,
        ]);
        AdminMessageRecipient::create(['admin_message_id' => $message->id, 'user_id' => $recipient->id]);

        $authorizedResponse = $this->actingAs($recipient)->get(route('communications.index'))->assertOk();
        $authorizedNavigation = $this->workspaceNavigationFrom($authorizedResponse->getContent());
        $this->assertStringContainsString('Administrative Messages', $authorizedNavigation);
        $this->assertStringContainsString('>1</span>', $authorizedNavigation);
        $this->assertStringContainsString('Unread communications available', $this->sidebarFrom($authorizedResponse->getContent()));
        $this->assertStringNotContainsString('This body is not shown', $authorizedNavigation);

        $departmentStaff = $this->staff(StaffRole::DepartmentStaff);
        $unauthorizedResponse = $this->actingAs($departmentStaff)->get(route('communications.index'))->assertOk();
        $this->assertStringNotContainsString('Administrative Messages', $this->workspaceNavigationFrom($unauthorizedResponse->getContent()));
        $this->assertStringNotContainsString('Unread communications available', $this->sidebarFrom($unauthorizedResponse->getContent()));
    }

    public function test_invalid_workspace_section_is_rejected_and_inactive_accounts_cannot_open_it(): void
    {
        $staff = $this->staff(StaffRole::Cr);
        $this->actingAs($staff)->get(route('communications.index', ['section' => 'oversight']))->assertSessionHasErrors('section');

        $staff->update(['is_active' => false]);
        $this->actingAs($staff)->get(route('communications.index'))->assertRedirect(route('login'));
    }

    private function sidebarFrom(string $html): string
    {
        $this->assertSame(1, preg_match('/<aside id="staff-navigation".*?<\/aside>/s', $html, $matches));

        return $matches[0];
    }

    private function workspaceNavigationFrom(string $html): string
    {
        $this->assertSame(1, preg_match('/<nav aria-label="Communications sections".*?<\/nav>/s', $html, $matches));

        return $matches[0];
    }

    private function assertAnchorIsActive(string $navigation, string $hrefFragment): void
    {
        $this->assertMatchesRegularExpression('/<a[^>]*href="[^"]*'.preg_quote($hrefFragment, '/').'[^"]*"[^>]*aria-current="page"/', $navigation);
    }

    private function staff(StaffRole $role): User
    {
        static $counter = 0;
        $counter++;

        return User::create([
            'employee_id' => 'WORKSPACE-'.$counter,
            'name' => 'Workspace Staff '.$counter,
            'username' => 'workspace-staff-'.$counter,
            'email' => 'workspace-staff-'.$counter.'@example.test',
            'password' => 'safe-password',
            'role' => $role,
            'is_active' => true,
            'department_id' => $role === StaffRole::SuperAdmin ? null : Department::customerRelations()->id,
        ]);
    }
}
