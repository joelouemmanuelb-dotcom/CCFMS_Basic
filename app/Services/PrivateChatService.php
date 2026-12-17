<?php

namespace App\Services;

use App\Enums\StaffRole;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\ConversationOversightReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PrivateChatService
{
    public function findOrCreate(User $actor, User $other): Conversation
    {
        $this->assertActive($actor); $this->assertActive($other);
        abort_if($actor->is($other), 422, 'A conversation requires two different participants.');
        [$one, $two] = $actor->id < $other->id ? [$actor, $other] : [$other, $actor];
        try {
            return DB::transaction(fn () => Conversation::query()->firstOrCreate(
                ['participant_one_id' => $one->id, 'participant_two_id' => $two->id],
                ['participant_one_snapshot' => $this->snapshot($one), 'participant_two_snapshot' => $this->snapshot($two)],
            ));
        } catch (\Illuminate\Database\QueryException $e) {
            return Conversation::query()->where('participant_one_id', $one->id)->where('participant_two_id', $two->id)->firstOrFail();
        }
    }

    public function participantConversation(User $actor, Conversation $conversation): Conversation
    {
        $this->assertActive($actor);
        abort_unless(in_array($actor->id, [$conversation->participant_one_id, $conversation->participant_two_id], true), 404);
        abort_if($conversation->is_archived || $conversation->is_restricted, 404);
        $otherId = $conversation->participant_one_id === $actor->id ? $conversation->participant_two_id : $conversation->participant_one_id;
        abort_unless(User::query()->whereKey($otherId)->where('is_active', true)->exists(), 404);
        return $conversation;
    }

    public function messages(User $actor, Conversation $conversation, ?string $search = null): Builder
    {
        $this->participantConversation($actor, $conversation);
        $query = $conversation->messages();
        if ($search !== null && trim($search) !== '') {
            if (DB::connection()->getDriverName() === 'pgsql') {
                $query->whereRaw("to_tsvector('english', body) @@ plainto_tsquery('english', ?)", [$search]);
            } else {
                $query->where('body', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%');
            }
        }
        return $query->orderBy('created_at')->orderBy('id')->getQuery();
    }

    public function send(User $actor, Conversation $conversation, string $body): ConversationMessage
    {
        $this->participantConversation($actor, $conversation);
        if (blank($body)) throw ValidationException::withMessages(['body' => 'A message is required.']);
        return $conversation->messages()->create(['sender_id' => $actor->id, 'body' => $body]);
    }

    public function review(User $reviewer, Conversation $conversation, string $reason): ConversationOversightReview
    {
        $this->assertActive($reviewer);
        abort_unless($reviewer->role === StaffRole::SuperAdmin, 403);
        if (mb_strlen(trim($reason)) < 10) throw ValidationException::withMessages(['reason' => 'A meaningful reason of at least 10 characters is required.']);
        return ConversationOversightReview::create(['conversation_id' => $conversation->id, 'reviewer_id' => $reviewer->id, 'action' => 'review', 'reason' => trim($reason), 'reviewed_at' => now('UTC')]);
    }

    public function oversightMessages(User $reviewer, Conversation $conversation): Builder
    {
        $this->assertSuperAdmin($reviewer);
        return $conversation->messages()->orderBy('created_at')->orderBy('id')->getQuery();
    }

    public function setRead(User $actor, Conversation $conversation): void
    {
        $this->participantConversation($actor, $conversation);
        $last = $conversation->messages()->orderByDesc('created_at')->orderByDesc('id')->value('id');
        DB::table('conversation_reads')->updateOrInsert(
            ['conversation_id' => $conversation->id, 'user_id' => $actor->id],
            ['last_read_message_id' => $last, 'read_at' => now('UTC'), 'updated_at' => now('UTC'), 'created_at' => now('UTC')],
        );
    }

    public function unreadCount(User $actor): int
    {
        $this->assertActive($actor);
        return Conversation::query()->where(fn ($q) => $q->where('participant_one_id', $actor->id)->orWhere('participant_two_id', $actor->id))
            ->where('is_archived', false)->where('is_restricted', false)
            ->whereHas('messages', fn ($q) => $q->where('sender_id', '<>', $actor->id))
            ->whereRaw('NOT EXISTS (SELECT 1 FROM conversation_reads r WHERE r.conversation_id = conversations.id AND r.user_id = ? AND r.last_read_message_id = (SELECT m.id FROM conversation_messages m WHERE m.conversation_id = conversations.id ORDER BY m.created_at DESC, m.id DESC LIMIT 1))', [$actor->id])
            ->count();
    }

    public function changeState(User $reviewer, Conversation $conversation, string $action, string $reason): Conversation
    {
        $this->assertSuperAdmin($reviewer);
        if (! in_array($action, ['archive', 'restrict'], true)) abort(422);
        if (mb_strlen(trim($reason)) < 10) throw ValidationException::withMessages(['reason' => 'A meaningful reason of at least 10 characters is required.']);
        return DB::transaction(function () use ($reviewer, $conversation, $action, $reason): Conversation {
            $locked = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
            $locked->update(['is_archived' => $action === 'archive' || $locked->is_archived, 'is_restricted' => true, 'state_actor_id' => $reviewer->id, 'state_reason' => trim($reason), 'state_changed_at' => now('UTC')]);
            $locked->oversightReviews()->create(['reviewer_id' => $reviewer->id, 'action' => $action, 'reason' => trim($reason), 'reviewed_at' => now('UTC')]);
            return $locked->refresh();
        });
    }

    private function assertSuperAdmin(User $user): void { $this->assertActive($user); abort_unless($user->role === StaffRole::SuperAdmin, 403); }

    private function assertActive(User $user): void { abort_unless($user->is_active, 403); }
    private function snapshot(User $user): array { return ['id' => $user->id, 'name' => $user->name, 'employee_id' => $user->employee_id, 'username' => $user->username, 'role' => $user->role?->value, 'department_id' => $user->department_id]; }
}
