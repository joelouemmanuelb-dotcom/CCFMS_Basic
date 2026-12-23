<?php

namespace App\Http\Controllers;

use App\Enums\StaffRole;
use App\Models\CommunicationRecipient;
use App\Models\CommunicationsMessage;
use App\Models\Department;
use App\Models\SystemHistoryEvent;
use App\Models\User;
use App\Notifications\CommunicationPublished;
use App\Notifications\LifecycleSystemNotification;
use App\Services\CommunicationsService;
use App\Services\SystemNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CommunicationsController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->is_active, 403);
        $section = $request->validate(['section' => ['nullable', Rule::in(['overview', 'announcements', 'warnings', 'notifications', 'sent'])]])['section'] ?? 'overview';
        $active = CommunicationRecipient::query()->where('user_id', $request->user()->id)->whereHas('message', fn ($q) => $q->where('active_until', '>', now('UTC')))
            ->when($section === 'announcements', fn ($q) => $q->whereHas('message', fn ($m) => $m->whereIn('category', ['announcement', 'memo'])))
            ->when($section === 'warnings', fn ($q) => $q->whereHas('message', fn ($m) => $m->where('category', 'warning')))
            ->when(in_array($section, ['notifications', 'sent'], true), fn ($q) => $q->whereRaw('1 = 0'))
            ->with('message.sender')->latest()->paginate(20)->withQueryString();
        $sent = CommunicationsMessage::query()->where('sender_id', $request->user()->id)->withCount(['recipients', 'recipients as acknowledged_count' => fn ($q) => $q->whereNotNull('acknowledged_at')])->latest('published_at')->paginate(20, ['*'], 'sent_page');
        $allNotifications = $request->user()->notifications()->whereIn('type', [CommunicationPublished::class, LifecycleSystemNotification::class])->latest()->get();
        $notificationLifecycle = app(SystemNotificationService::class);
        $activeNotifications = $section === 'sent' ? collect() : $allNotifications->filter(fn ($n) => $notificationLifecycle->isActive($n))->values();
        if (! in_array($section, ['overview', 'notifications'], true)) {
            $activeNotifications = collect();
        }

        return view('communications.index', compact('active', 'sent', 'activeNotifications', 'section'));
    }

    public function history(Request $request): View
    {
        abort_unless($request->user()->is_active, 403);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::in(['all', 'announcement', 'memo', 'warning', 'internal_notification'])],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $user = $request->user();
        $isSuperAdmin = $user->role === StaffRole::SuperAdmin;
        $messages = CommunicationsMessage::query()->where('active_until', '<=', now('UTC'))
            ->when(! $isSuperAdmin, fn ($q) => $q->where(fn ($w) => $w->where('sender_id', $user->id)->orWhereHas('recipients', fn ($r) => $r->where('user_id', $user->id))))
            ->when(($filters['category'] ?? 'all') !== 'all' && ($filters['category'] ?? 'all') !== 'internal_notification', fn ($q) => $q->where('category', $filters['category']))
            ->when(($filters['category'] ?? null) === 'internal_notification', fn ($q) => $q->whereRaw('1 = 0'))
            ->when(! empty($filters['search']), fn ($q) => $q->where(fn ($w) => $w->where('subject', 'like', '%'.$filters['search'].'%')->orWhere('body', 'like', '%'.$filters['search'].'%')))
            ->when(! empty($filters['from']), fn ($q) => $q->where('published_at', '>=', Carbon::parse($filters['from'], 'Asia/Manila')->startOfDay()->utc()))
            ->when(! empty($filters['to']), fn ($q) => $q->where('published_at', '<=', Carbon::parse($filters['to'], 'Asia/Manila')->endOfDay()->utc()))
            ->with(['recipients' => fn ($q) => $q->when(! $isSuperAdmin, fn ($r) => $r->where('user_id', $user->id))])
            ->latest('published_at')->paginate(20, ['*'], 'messages_page')->withQueryString();
        $messageIds = $messages->getCollection()->modelKeys();
        $archiveDates = SystemHistoryEvent::query()->where('event_type', 'communications.archived')->where('source_type', 'communications_message')->whereIn('source_id', array_map('strval', $messageIds))->pluck('occurred_at', 'source_id');
        $messages->getCollection()->each(function (CommunicationsMessage $message) use ($archiveDates): void {
            $message->setAttribute('history_archived_at', $archiveDates[(string) $message->id] ?? $message->active_until);
        });

        $notifications = $user->notifications()->where('type', LifecycleSystemNotification::class)->where('data->lifecycle', 'internal')->where('data->active_until', '<=', now('UTC')->toIso8601String())
            ->when(($filters['category'] ?? 'all') !== 'all' && ($filters['category'] ?? 'all') !== 'internal_notification', fn ($q) => $q->whereRaw('1 = 0'))
            ->when(! empty($filters['search']), fn ($q) => $q->where(fn ($w) => $w->where('data->subject', 'like', '%'.$filters['search'].'%')->orWhere('data->body', 'like', '%'.$filters['search'].'%')))
            ->when(! empty($filters['from']), fn ($q) => $q->where('created_at', '>=', Carbon::parse($filters['from'], 'Asia/Manila')->startOfDay()->utc()))
            ->when(! empty($filters['to']), fn ($q) => $q->where('created_at', '<=', Carbon::parse($filters['to'], 'Asia/Manila')->endOfDay()->utc()))
            ->latest()->paginate(20, ['*'], 'notifications_page')->withQueryString();

        return view('communications.history', compact('messages', 'notifications', 'filters', 'isSuperAdmin'));
    }

    public function historyShow(Request $request, CommunicationsMessage $message): View
    {
        $user = $request->user();
        abort_unless($user->is_active, 403);
        abort_unless($message->active_until->lessThanOrEqualTo(now('UTC')), 404);
        $recipient = $message->recipients()->where('user_id', $user->id)->first();
        $isSender = (int) $message->sender_id === (int) $user->id;
        $isSuperAdmin = $user->role === StaffRole::SuperAdmin;
        abort_unless($isSuperAdmin || $isSender || $recipient !== null, 404);
        $canSeeRecipientStatus = $isSuperAdmin || $isSender;
        $recipients = $canSeeRecipientStatus ? $message->recipients()->orderBy('id')->get() : collect([$recipient]);
        $archiveEvent = SystemHistoryEvent::query()->where('event_type', 'communications.archived')->where('source_type', 'communications_message')->where('source_id', (string) $message->id)->first();

        return view('communications.history-show', compact('message', 'recipient', 'recipients', 'canSeeRecipientStatus', 'archiveEvent'));
    }

    public function historyNotification(Request $request, string $notification): View
    {
        $user = $request->user();
        abort_unless($user->is_active, 403);
        $item = $user->notifications()->whereKey($notification)->where('type', LifecycleSystemNotification::class)->where('data->lifecycle', 'internal')->firstOrFail();
        abort_unless(isset($item->data['active_until']) && Carbon::parse($item->data['active_until'])->lessThanOrEqualTo(now('UTC')), 404);
        $item->markAsRead();

        return view('communications.history-notification', compact('item'));
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('send-any-communication'), 403);

        return view('communications.create', ['departments' => Department::query()->where('is_active', true)->orderBy('name')->get(), 'staff' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'role', 'department_id'])]);
    }

    public function store(Request $request, CommunicationsService $communications): RedirectResponse
    {
        abort_unless($request->user()->can('send-any-communication'), 403);
        $data = $request->validate(['category' => ['required', Rule::in(['announcement', 'memo', 'warning'])], 'severity' => ['required_if:category,warning', 'nullable', Rule::in(['low', 'moderate', 'high', 'critical'])], 'subject' => ['required', 'string', 'max:200'], 'body' => ['required', 'string', 'max:30000'], 'audience_type' => ['required', Rule::in(['individual', 'department', 'management', 'organization'])], 'department_ids' => ['sometimes', 'array', 'max:100'], 'department_ids.*' => ['integer', 'distinct', 'exists:departments,id'], 'user_ids' => ['sometimes', 'array', 'max:500'], 'user_ids.*' => ['integer', 'distinct', 'exists:users,id'], 'requires_acknowledgment' => ['sometimes', 'boolean']]);
        $message = $communications->publish($request->user(), $data);

        return to_route('communications.show', $message)->with('status', 'Communication published.');
    }

    public function show(Request $request, CommunicationsMessage $message, CommunicationsService $communications): View
    {
        abort_unless($request->user()->is_active, 403);
        $recipient = $communications->recipient($request->user(), $message);

        return view('communications.show', compact('message', 'recipient'));
    }

    public function acknowledge(Request $request, CommunicationsMessage $message, CommunicationsService $communications): RedirectResponse
    {
        $communications->acknowledge($request->user(), $message);

        return back()->with('status', 'Acknowledgment recorded.');
    }

    public function sent(Request $request, CommunicationsMessage $message): View
    {
        abort_unless($request->user()->is_active && $message->sender_id === $request->user()->id, 404);

        return view('communications.sent-show', ['message' => $message->load('recipients.user')]);
    }

    public function notification(Request $request, string $notification): RedirectResponse
    {
        abort_unless($request->user()->is_active, 403);
        $item = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        if ($item->type === CommunicationPublished::class) {
            $id = $item->data['communication_message_id'] ?? null;
            $message = CommunicationsMessage::query()->findOrFail($id);
            $message->recipients()->where('user_id', $request->user()->id)->firstOrFail();
            $item->markAsRead();

            return to_route('communications.show', $message);
        }
        abort_unless($item->type === LifecycleSystemNotification::class, 404);
        $data = $item->data;
        $lifecycle = $data['lifecycle'] ?? null;
        if ($lifecycle === 'operational') {
            if (! empty($data['completed_at'])) {
                $item->markAsRead();

                return to_route('communications.index');
            }
            abort_unless(($data['destination'] ?? null) === 'pending-events.index' && $request->user()->can('view-pending-events'), 403);
            $item->markAsRead();

            return to_route('pending-events.index');
        }
        abort_unless($lifecycle === 'internal', 404);
        if (($data['destination'] ?? 'communications.index') === 'pending-events.index') {
            abort_unless($request->user()->can('view-pending-events'), 403);
            $item->markAsRead();

            return to_route('pending-events.index');
        }
        abort_unless(($data['destination'] ?? 'communications.index') === 'communications.index', 404);
        $item->markAsRead();

        return to_route('communications.index');
    }
}
