<?php

namespace App\Services\Helpdesk;

use App\Enums\AuditCategory;
use App\Enums\ConversationStatus;
use App\Enums\MessageSenderType;
use App\Events\Helpdesk\ConversationUpdated;
use App\Events\Helpdesk\MessageCreated;
use App\Exceptions\ApiException;
use App\Jobs\GenerateBotReply;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Helpdesk conversation lifecycle: bot → waiting_for_agent → with_agent → closed.
 * Status changes are conditional UPDATEs, so concurrent requests cannot both succeed.
 * Broadcasts and the bot job are dispatched only after the transaction commits.
 */
class HelpdeskService
{
    public const NOTICE_WAITING = 'An agent will reply soon.';

    public const NOTICE_CLOSED = 'The conversation was closed.';

    public const NOTICE_ASSISTANT_UNAVAILABLE = 'The assistant is not available right now. You can ask for a human agent.';

    private const MAX_BODY_LENGTH = 2000;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CallService $calls,
    ) {}

    public function openConversation(User $user): ?Conversation
    {
        return $user->conversations()
            ->where('status', '!=', ConversationStatus::Closed->value)
            ->latest('id')
            ->first();
    }

    public function withMessages(Conversation $conversation): Conversation
    {
        return $conversation->load([
            'agent:id,name',
            'messages' => fn ($query) => $query->orderBy('id')->with('sender:id,name'),
        ]);
    }

    /** @return Collection<int, Message> */
    public function messagesAfter(Conversation $conversation, ?int $afterId): Collection
    {
        return $conversation->messages()
            ->when($afterId, fn ($query) => $query->where('id', '>', $afterId))
            ->orderBy('id')
            ->with('sender:id,name')
            ->get();
    }

    /** Stores the user's message in the open conversation, or in a new one after a close. */
    public function sendUserMessage(User $user, string $body): Message
    {
        $message = DB::transaction(function () use ($user, $body) {
            // Serialises concurrent first messages of one user, so only one open conversation is created.
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $conversation = $this->openConversation($user) ?? $this->startConversation($user);

            return $this->addMessage($conversation, MessageSenderType::User, $body, $user);
        });

        // Only the bot answers; after the handover a human does.
        if ($message->conversation->status === ConversationStatus::Bot) {
            GenerateBotReply::dispatch($message->conversation);
        }

        return $message;
    }

    public function requestHandover(Conversation $conversation, User $user): Conversation
    {
        $this->ensureOpen($conversation);

        // Idempotent: already waiting or with an agent is fine.
        $this->handOver($conversation, $user);

        return $conversation->refresh();
    }

    public function claim(Conversation $conversation, User $agent): Conversation
    {
        $claimed = DB::transaction(function () use ($conversation, $agent) {
            $changed = $this->transition($conversation, [ConversationStatus::WaitingForAgent], [
                'status' => ConversationStatus::WithAgent->value,
                'agent_id' => $agent->id,
            ]);

            if ($changed) {
                $this->addMessage($conversation, MessageSenderType::System, "{$agent->name} joined the conversation.");
                $this->audit->log(AuditCategory::Audit, 'helpdesk.agent.assigned', $agent, $conversation);
                event(new ConversationUpdated($conversation));
            }

            return $changed;
        });

        if (! $claimed) {
            throw $conversation->refresh()->status === ConversationStatus::WithAgent
                ? new ApiException(409, 'CONVERSATION_ALREADY_CLAIMED', 'Another agent has already claimed this conversation.')
                : new ApiException(409, 'CONVERSATION_NOT_WAITING', 'The conversation is not waiting for an agent.');
        }

        return $conversation;
    }

    public function sendAgentMessage(Conversation $conversation, User $agent, string $body): Message
    {
        if ($conversation->status !== ConversationStatus::WithAgent) {
            throw new ApiException(409, 'CONVERSATION_NOT_ACTIVE', 'The conversation is not active.');
        }

        return DB::transaction(fn () => $this->addMessage($conversation, MessageSenderType::Agent, $body, $agent));
    }

    /** Owner or agent closes; closing twice is a no-op. */
    public function close(Conversation $conversation, User $user): Conversation
    {
        $closed = DB::transaction(function () use ($conversation, $user) {
            $changed = $this->transition(
                $conversation,
                [ConversationStatus::Bot, ConversationStatus::WaitingForAgent, ConversationStatus::WithAgent],
                ['status' => ConversationStatus::Closed->value, 'closed_at' => now()],
            );

            if ($changed) {
                $this->addMessage($conversation, MessageSenderType::System, self::NOTICE_CLOSED);
                $this->audit->log(AuditCategory::Audit, 'helpdesk.conversation.closed', $user, $conversation, [
                    'closed_by' => $user->role->value,
                ]);
                event(new ConversationUpdated($conversation));
            }

            return $changed;
        });

        if ($closed) {
            $this->calls->end($conversation, $user, 'conversation_closed');
        }

        return $conversation->refresh();
    }

    /**
     * @param  array{status?: ?string, mine?: ?bool}  $filters
     * @return LengthAwarePaginator<int, Conversation>
     */
    public function listForAgents(array $filters, User $agent): LengthAwarePaginator
    {
        return Conversation::query()
            ->with(['user:id,name', 'agent:id,name', 'latestMessage'])
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['mine'] ?? false, fn ($query) => $query->where('agent_id', $agent->id))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();
    }

    /** True while the newest user/bot message is still unanswered (a burst of messages gets one answer). */
    public function awaitsBotReply(Conversation $conversation): bool
    {
        $latest = $conversation->messages()
            ->whereIn('sender_type', [MessageSenderType::User->value, MessageSenderType::Bot->value])
            ->latest('id')
            ->first();

        return $conversation->status === ConversationStatus::Bot && $latest?->sender_type === MessageSenderType::User;
    }

    public function storeBotReply(Conversation $conversation, AssistantReply $reply): void
    {
        DB::transaction(function () use ($conversation, $reply) {
            $this->addMessage($conversation, MessageSenderType::Bot, Str::limit($reply->answer, self::MAX_BODY_LENGTH));

            if ($reply->handover) {
                $this->handOver($conversation, null);
            }
        });
    }

    public function addSystemNotice(Conversation $conversation, string $text): Message
    {
        return DB::transaction(fn () => $this->addMessage($conversation, MessageSenderType::System, $text));
    }

    public function ensureOpen(Conversation $conversation): void
    {
        if (! $conversation->isOpen()) {
            throw new ApiException(409, 'CONVERSATION_CLOSED', 'The conversation is closed.');
        }
    }

    /** bot → waiting_for_agent; $user is null when the assistant recognised the request. */
    private function handOver(Conversation $conversation, ?User $user): void
    {
        DB::transaction(function () use ($conversation, $user) {
            $changed = $this->transition($conversation, [ConversationStatus::Bot], [
                'status' => ConversationStatus::WaitingForAgent->value,
                'handed_over_at' => now(),
            ]);

            if ($changed) {
                $this->addMessage($conversation, MessageSenderType::System, self::NOTICE_WAITING);
                $this->audit->log(AuditCategory::Audit, 'helpdesk.handover.requested', $user, $conversation, [
                    'source' => $user ? 'user' : 'assistant',
                ]);
                event(new ConversationUpdated($conversation));
            }
        });
    }

    private function startConversation(User $user): Conversation
    {
        $conversation = new Conversation(['status' => ConversationStatus::Bot]);
        $conversation->user()->associate($user);
        $conversation->save();

        return $conversation;
    }

    private function addMessage(Conversation $conversation, MessageSenderType $type, string $body, ?User $sender = null): Message
    {
        $message = new Message(['sender_type' => $type, 'sender_id' => $sender?->id, 'body' => $body]);
        $message->conversation()->associate($conversation);
        $message->save();
        $message->setRelation('sender', $sender);

        event(new MessageCreated($message));

        return $message;
    }

    /**
     * Conditional UPDATE ... WHERE id = ? AND status IN (...): only one concurrent request wins.
     *
     * @param  list<ConversationStatus>  $from
     * @param  array<string, mixed>  $changes
     */
    private function transition(Conversation $conversation, array $from, array $changes): bool
    {
        $updated = Conversation::query()
            ->whereKey($conversation->id)
            ->whereIn('status', array_map(fn (ConversationStatus $status) => $status->value, $from))
            ->update($changes);

        $conversation->refresh();

        return $updated === 1;
    }
}
