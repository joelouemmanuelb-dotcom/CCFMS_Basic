<?php

namespace App\Http\Controllers;

use App\Enums\StaffRole;
use App\Models\AdminMessage;
use App\Models\AdminMessageRecipient;
use App\Models\User;
use App\Services\SystemHistoryWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminMessageController extends Controller
{
    public function inbox(Request $request): View
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', Rule::in(['all', 'read', 'unread'])], 'sender_id' => ['nullable', 'integer']]);
        $messages = AdminMessage::query()->whereHas('recipients', fn ($query) => $query->where('user_id', $request->user()->id)->whereNull('archived_at'))
            ->with(['sender:id,name,role', 'recipients' => fn ($query) => $query->where('user_id', $request->user()->id)])
            ->when(($filters['search'] ?? '') !== '', fn ($query) => $query->where(function ($query) use ($filters): void { $query->where('subject', 'like', '%'.$filters['search'].'%')->orWhere('body', 'like', '%'.$filters['search'].'%'); }))
            ->when(($filters['status'] ?? 'all') !== 'all', fn ($query) => $query->whereHas('recipients', fn ($query) => $query->where('user_id', $request->user()->id)->whereNull('archived_at')->when($filters['status'] === 'unread', fn ($q) => $q->whereNull('read_at'), fn ($q) => $q->whereNotNull('read_at'))))
            ->when(isset($filters['sender_id']), fn ($query) => $query->where('sender_id', $filters['sender_id']))
            ->latest()->paginate(15)->withQueryString();

        $participants = User::query()->whereIn('id', AdminMessage::query()->whereHas('recipients', fn ($query) => $query->where('user_id', $request->user()->id))->select('sender_id'))->orderBy('name')->get(['id', 'name']);

        return view('admin-messages.index', ['messages' => $messages, 'filters' => $filters, 'folder' => 'inbox', 'participants' => $participants]);
    }

    public function sent(Request $request): View
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'recipient_id' => ['nullable', 'integer'], 'priority' => ['nullable', Rule::in(['all', 'low', 'normal', 'high'])]]);
        $messages = AdminMessage::query()->where('sender_id', $request->user()->id)->with(['recipients.user:id,name,role'])
            ->when(($filters['search'] ?? '') !== '', fn ($query) => $query->where(function ($query) use ($filters): void { $query->where('subject', 'like', '%'.$filters['search'].'%')->orWhere('body', 'like', '%'.$filters['search'].'%'); }))
            ->when(isset($filters['recipient_id']), fn ($query) => $query->whereHas('recipients', fn ($recipient) => $recipient->where('user_id', $filters['recipient_id'])))
            ->when(($filters['priority'] ?? 'all') !== 'all', fn ($query) => $query->where('priority', $filters['priority']))
            ->latest()->paginate(15)->withQueryString();

        $participants = User::query()->whereIn('id', AdminMessageRecipient::query()->whereIn('admin_message_id', AdminMessage::query()->where('sender_id', $request->user()->id)->select('id'))->select('user_id'))->orderBy('name')->get(['id', 'name']);

        return view('admin-messages.index', ['messages' => $messages, 'filters' => $filters, 'folder' => 'sent', 'participants' => $participants]);
    }

    public function create(Request $request): View
    {
        return view('admin-messages.create', ['recipients' => $this->eligibleRecipients($request->user())->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $allowedRoles = [StaffRole::Admin->value, StaffRole::SuperAdmin->value];
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:200'], 'body' => ['required', 'string', 'max:20000'],
            'priority' => ['required', Rule::in(['low', 'normal', 'high'])], 'is_announcement' => ['sometimes', 'boolean'],
            'requires_acknowledgment' => ['sometimes', 'boolean'], 'recipients' => ['required', 'array', 'min:1', 'max:50'],
            'recipients.*' => ['required', 'integer', 'distinct', Rule::exists('users', 'id')->where(fn ($query) => $query->whereIn('role', $allowedRoles)->where('is_active', true))],
        ]);
        abort_if(in_array($request->user()->id, array_map('intval', $data['recipients']), true), 422, 'Remove yourself from the recipient list.');

        $message = DB::transaction(function () use ($request, $data): AdminMessage {
            $message = AdminMessage::create([
                'sender_id' => $request->user()->id, 'subject' => $data['subject'], 'body' => $data['body'],
                'priority' => $data['priority'], 'is_announcement' => (bool) ($data['is_announcement'] ?? false),
                'requires_acknowledgment' => (bool) ($data['requires_acknowledgment'] ?? false),
            ]);
            app(SystemHistoryWriter::class)->record(
                'message.created',
                $request->user(),
                details: [
                    'priority' => $message->priority,
                    'is_announcement' => (bool) $message->is_announcement,
                    'requires_acknowledgment' => (bool) $message->requires_acknowledgment,
                    'recipient_count' => count($data['recipients']),
                ],
                source: $message,
            );
            foreach ($data['recipients'] as $recipientId) {
                $recipient = AdminMessageRecipient::create(['admin_message_id' => $message->id, 'user_id' => $recipientId]);
                $recipientUser = User::query()->findOrFail($recipientId);
                app(SystemHistoryWriter::class)->record(
                    'message.recipient_assigned',
                    $request->user(),
                    $recipientUser,
                    details: ['message_id' => $message->id],
                    source: $recipient,
                );
            }

            return $message;
        });

        return to_route('admin-messages.show', $message)->with('status', 'Message sent.');
    }

    public function show(Request $request, AdminMessage $adminMessage): View
    {
        $recipient = $adminMessage->recipients()->where('user_id', $request->user()->id)->first();
        abort_unless($adminMessage->sender_id === $request->user()->id || $recipient !== null, 404);
        if ($recipient && $recipient->read_at === null) {
            $recipient = DB::transaction(function () use ($request, $adminMessage, $recipient): AdminMessageRecipient {
                $lockedRecipient = $adminMessage->recipients()->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
                if ($lockedRecipient->read_at === null) {
                    $lockedRecipient->forceFill(['read_at' => now('UTC')])->save();
                    app(SystemHistoryWriter::class)->record(
                        'message.read', $request->user(), $request->user(),
                        details: ['message_id' => $adminMessage->id],
                        source: $lockedRecipient,
                        deduplicationKey: 'message-recipient:'.$lockedRecipient->id.':read',
                    );
                }

                return $lockedRecipient->refresh();
            });
        }

        return view('admin-messages.show', ['message' => $adminMessage->load(['sender:id,name,role', 'recipients.user:id,name,role']), 'recipient' => $recipient]);
    }

    public function acknowledge(Request $request, AdminMessage $adminMessage): RedirectResponse
    {
        abort_unless($adminMessage->requires_acknowledgment, 404);
        DB::transaction(function () use ($request, $adminMessage): void {
            $recipient = $adminMessage->recipients()->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            if ($recipient->acknowledged_at === null) {
                $recipient->forceFill(['acknowledged_at' => now('UTC')])->save();
                app(SystemHistoryWriter::class)->record(
                    'message.acknowledged', $request->user(), $request->user(),
                    details: ['message_id' => $adminMessage->id],
                    source: $recipient,
                    deduplicationKey: 'message-recipient:'.$recipient->id.':acknowledged',
                );
            }
        });

        return to_route('admin-messages.show', $adminMessage)->with('status', 'Acknowledgment recorded.');
    }

    public function archive(Request $request, AdminMessage $adminMessage): RedirectResponse
    {
        DB::transaction(function () use ($request, $adminMessage): void {
            $recipient = $adminMessage->recipients()->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            if ($recipient->archived_at === null) {
                $recipient->forceFill(['archived_at' => now('UTC')])->save();
                app(SystemHistoryWriter::class)->record(
                    'message.archived', $request->user(), $request->user(),
                    details: ['message_id' => $adminMessage->id],
                    source: $recipient,
                    deduplicationKey: 'message-recipient:'.$recipient->id.':archived',
                );
            }
        });

        return to_route('admin-messages.inbox')->with('status', 'Message archived from your inbox.');
    }

    private function eligibleRecipients(User $actor)
    {
        return User::query()->where('is_active', true)->whereIn('role', [StaffRole::Admin->value, StaffRole::SuperAdmin->value])->where('id', '<>', $actor->id)->orderBy('name');
    }
}
