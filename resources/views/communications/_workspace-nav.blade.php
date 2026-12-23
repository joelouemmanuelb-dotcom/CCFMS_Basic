@php
    $communicationsWorkspaceRoute = request()->routeIs('communications.*', 'admin-messages.*', 'private-chat.*', 'private-chat-oversight.*');
@endphp

@if ($communicationsWorkspaceRoute)
    @php
        $workspaceSection = request()->routeIs('communications.index') ? request()->query('section', 'overview') : null;
        $unreadCounts = $communicationsUnreadCounts ?? app(\App\Services\CommunicationsWorkspaceService::class)->unreadCounts(auth()->user());
        $hasUnreadCommunication = collect($unreadCounts)->contains(fn (int $count): bool => $count > 0);
    @endphp
    <nav aria-label="Communications sections" class="mx-auto mb-6 max-w-7xl rounded-xl border border-slate-200 bg-white p-2 shadow-sm dark:border-slate-700 dark:bg-slate-900">
        <div class="flex flex-wrap gap-1">
            @php($overviewActive = request()->routeIs('communications.show') || (request()->routeIs('communications.index') && ! in_array($workspaceSection, ['announcements', 'warnings', 'notifications', 'sent'], true)))
            <a href="{{ route('communications.index') }}" @if($overviewActive) aria-current="page" @endif @class(['rounded-lg px-3 py-2 text-sm font-medium', 'bg-blue-50 text-blue-800 dark:bg-blue-950 dark:text-blue-200' => $overviewActive, 'text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800' => ! $overviewActive])>
                Overview / Inbox @if($unreadCounts['inbox'] > 0)<span class="ml-1 rounded-full bg-blue-700 px-2 py-0.5 text-xs text-white">{{ $unreadCounts['inbox'] }}</span>@endif
            </a>
            @php($chatActive = request()->routeIs('private-chat.*'))
            <a href="{{ route('private-chat.index') }}" @if($chatActive) aria-current="page" @endif @class(['rounded-lg px-3 py-2 text-sm font-medium', 'bg-blue-50 text-blue-800 dark:bg-blue-950 dark:text-blue-200' => $chatActive, 'text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800' => ! $chatActive])>
                Private Chats @if($unreadCounts['private_chats'] > 0)<span class="ml-1 rounded-full bg-blue-700 px-2 py-0.5 text-xs text-white">{{ $unreadCounts['private_chats'] }}</span>@endif
            </a>
            @php($announcementsActive = (request()->routeIs('communications.index') && $workspaceSection === 'announcements') || request()->routeIs('communications.create', 'communications.store'))
            <a href="{{ route('communications.index', ['section' => 'announcements']) }}" @if($announcementsActive) aria-current="page" @endif @class(['rounded-lg px-3 py-2 text-sm font-medium', 'bg-blue-50 text-blue-800 dark:bg-blue-950 dark:text-blue-200' => $announcementsActive, 'text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800' => ! $announcementsActive])>
                Announcements and Memos @if($unreadCounts['announcements'] > 0)<span class="ml-1 rounded-full bg-blue-700 px-2 py-0.5 text-xs text-white">{{ $unreadCounts['announcements'] }}</span>@endif
            </a>
            @php($warningsActive = request()->routeIs('communications.index') && $workspaceSection === 'warnings')
            <a href="{{ route('communications.index', ['section' => 'warnings']) }}" @if($warningsActive) aria-current="page" @endif @class(['rounded-lg px-3 py-2 text-sm font-medium', 'bg-blue-50 text-blue-800 dark:bg-blue-950 dark:text-blue-200' => $warningsActive, 'text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800' => ! $warningsActive])>
                Warnings @if($unreadCounts['warnings'] > 0)<span class="ml-1 rounded-full bg-blue-700 px-2 py-0.5 text-xs text-white">{{ $unreadCounts['warnings'] }}</span>@endif
            </a>
            @php($notificationsActive = (request()->routeIs('communications.index') && $workspaceSection === 'notifications') || request()->routeIs('communications.notification'))
            <a href="{{ route('communications.index', ['section' => 'notifications']) }}" @if($notificationsActive) aria-current="page" @endif @class(['rounded-lg px-3 py-2 text-sm font-medium', 'bg-blue-50 text-blue-800 dark:bg-blue-950 dark:text-blue-200' => $notificationsActive, 'text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800' => ! $notificationsActive])>
                System Notifications @if($unreadCounts['notifications'] > 0)<span class="ml-1 rounded-full bg-blue-700 px-2 py-0.5 text-xs text-white">{{ $unreadCounts['notifications'] }}</span>@endif
            </a>
            @php($sentActive = (request()->routeIs('communications.index') && $workspaceSection === 'sent') || request()->routeIs('communications.sent'))
            <a href="{{ route('communications.index', ['section' => 'sent']) }}" @if($sentActive) aria-current="page" @endif @class(['rounded-lg px-3 py-2 text-sm font-medium', 'bg-blue-50 text-blue-800 dark:bg-blue-950 dark:text-blue-200' => $sentActive, 'text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800' => ! $sentActive])>Sent</a>
            @php($historyActive = request()->routeIs('communications.history*'))
            <a href="{{ route('communications.history') }}" @if($historyActive) aria-current="page" @endif @class(['rounded-lg px-3 py-2 text-sm font-medium', 'bg-blue-50 text-blue-800 dark:bg-blue-950 dark:text-blue-200' => $historyActive, 'text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800' => ! $historyActive])>Communication History</a>
            @can('access-admin-messaging')
                @php($adminMessagesActive = request()->routeIs('admin-messages.*'))
                <a href="{{ route('admin-messages.inbox') }}" @if($adminMessagesActive) aria-current="page" @endif @class(['rounded-lg px-3 py-2 text-sm font-medium', 'bg-blue-50 text-blue-800 dark:bg-blue-950 dark:text-blue-200' => $adminMessagesActive, 'text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800' => ! $adminMessagesActive])>
                    Administrative Messages @if($unreadCounts['admin_messages'] > 0)<span class="ml-1 rounded-full bg-blue-700 px-2 py-0.5 text-xs text-white">{{ $unreadCounts['admin_messages'] }}</span>@endif
                </a>
            @endcan
            @can('private-chat-oversight')
                @php($oversightActive = request()->routeIs('private-chat-oversight.*'))
                <a href="{{ route('private-chat-oversight.index') }}" @if($oversightActive) aria-current="page" @endif @class(['rounded-lg px-3 py-2 text-sm font-medium', 'bg-blue-50 text-blue-800 dark:bg-blue-950 dark:text-blue-200' => $oversightActive, 'text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800' => ! $oversightActive])>Chat Oversight</a>
            @endcan
        </div>
        <span class="sr-only" aria-live="polite">{{ $hasUnreadCommunication ? 'Unread communications are available.' : 'No unread communications.' }}</span>
    </nav>
@endif
