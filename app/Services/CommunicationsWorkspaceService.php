<?php

namespace App\Services;

use App\Models\AdminMessageRecipient;
use App\Models\CommunicationRecipient;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class CommunicationsWorkspaceService
{
    /**
     * Return user-scoped unread counts for the Communications navigation.
     * Counts are only metadata for records the current user can access.
     *
     * @return array{inbox:int,announcements:int,warnings:int,notifications:int,private_chats:int,admin_messages:int}
     */
    public function unreadCounts(User $user): array
    {
        $counts = [
            'inbox' => 0,
            'announcements' => 0,
            'warnings' => 0,
            'notifications' => 0,
            'private_chats' => 0,
            'admin_messages' => 0,
        ];

        if (! $user->is_active) {
            return $counts;
        }

        $unreadRecipients = CommunicationRecipient::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->whereHas('message', fn ($query) => $query->where('active_until', '>', now('UTC')));

        $counts['inbox'] = (clone $unreadRecipients)->count();
        $counts['announcements'] = (clone $unreadRecipients)->whereHas('message', fn ($query) => $query->whereIn('category', ['announcement', 'memo']))->count();
        $counts['warnings'] = (clone $unreadRecipients)->whereHas('message', fn ($query) => $query->where('category', 'warning'))->count();
        $counts['notifications'] = app(SystemNotificationService::class)->activeUnreadCount($user);
        $counts['private_chats'] = app(PrivateChatService::class)->unreadCount($user);

        if (Gate::forUser($user)->allows('access-admin-messaging')) {
            $counts['admin_messages'] = AdminMessageRecipient::query()
                ->where('user_id', $user->id)
                ->whereNull('read_at')
                ->whereNull('archived_at')
                ->count();
        }

        return $counts;
    }
}
