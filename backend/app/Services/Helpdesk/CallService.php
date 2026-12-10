<?php

namespace App\Services\Helpdesk;

use App\Enums\AuditCategory;
use App\Enums\ConversationStatus;
use App\Events\Helpdesk\CallSignal;
use App\Events\Helpdesk\CallUpdated;
use App\Exceptions\ApiException;
use App\Models\Conversation;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Cache;

/**
 * Voice call between the assigned agent and the customer of a conversation.
 * The audio goes peer to peer (WebRTC); the server only keeps the call state
 * in the cache and relays the connection setup messages to the other party.
 * One call per conversation; a lock serialises the state changes, and the
 * cache expiry clears a call that nobody ended (e.g. a crashed browser).
 */
class CallService
{
    private const RING_SECONDS = 45;

    private const MAX_CALL_SECONDS = 2 * 60 * 60;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array<string, mixed>|null */
    public function current(Conversation $conversation): ?array
    {
        return Cache::get($this->key($conversation));
    }

    /** @return array<string, mixed> */
    public function start(Conversation $conversation, User $agent): array
    {
        if ($conversation->status !== ConversationStatus::WithAgent) {
            throw new ApiException(409, 'CONVERSATION_NOT_ACTIVE', 'The conversation is not active.');
        }

        return $this->locked($conversation, function () use ($conversation, $agent) {
            if ($this->current($conversation)) {
                throw new ApiException(409, 'CALL_IN_PROGRESS', 'A call is already in progress.');
            }

            $conversation->loadMissing('user:id,name');
            $call = [
                'conversation_id' => $conversation->id,
                'status' => 'ringing',
                'caller' => ['id' => $agent->id, 'name' => $agent->name],
                'callee' => ['id' => $conversation->user->id, 'name' => $conversation->user->name],
                'started_at' => now()->toIso8601String(),
                'answered_at' => null,
                'ended_at' => null,
                'end_reason' => null,
            ];

            Cache::put($this->key($conversation), $call, self::RING_SECONDS);
            $this->audit->log(AuditCategory::Audit, 'call.started', $agent, $conversation);
            event(new CallUpdated($call));

            return $call;
        });
    }

    /** @return array<string, mixed> */
    public function accept(Conversation $conversation, User $user): array
    {
        return $this->locked($conversation, function () use ($conversation, $user) {
            $call = $this->ringing($conversation);
            $call['status'] = 'active';
            $call['answered_at'] = now()->toIso8601String();

            Cache::put($this->key($conversation), $call, self::MAX_CALL_SECONDS);
            $this->audit->log(AuditCategory::Audit, 'call.accepted', $user, $conversation);
            event(new CallUpdated($call));

            return $call;
        });
    }

    /** @return array<string, mixed> */
    public function decline(Conversation $conversation, User $user): array
    {
        return $this->locked($conversation, function () use ($conversation, $user) {
            $call = $this->ringing($conversation);
            $call['status'] = 'declined';
            $call['ended_at'] = now()->toIso8601String();

            Cache::forget($this->key($conversation));
            $this->audit->log(AuditCategory::Audit, 'call.declined', $user, $conversation);
            event(new CallUpdated($call));

            return $call;
        });
    }

    /** Hang up, timeout, page left, closed conversation; ending twice is a no-op. */
    public function end(Conversation $conversation, User $user, string $reason): void
    {
        $this->locked($conversation, function () use ($conversation, $user, $reason) {
            $call = $this->current($conversation);
            if (! $call) {
                return;
            }

            $call['status'] = 'ended';
            $call['ended_at'] = now()->toIso8601String();
            $call['end_reason'] = $reason;

            Cache::forget($this->key($conversation));
            $this->audit->log(AuditCategory::Audit, 'call.ended', $user, $conversation, array_filter([
                'reason' => $reason,
                'duration_seconds' => $call['answered_at']
                    ? (int) now()->diffInSeconds($call['answered_at'], true)
                    : null,
            ], fn ($value) => $value !== null));
            event(new CallUpdated($call));
        });
    }

    /**
     * Relays a WebRTC setup message (offer, answer, ICE candidate) to the other party.
     *
     * @param  array<string, mixed>  $payload
     */
    public function signal(Conversation $conversation, User $from, string $type, array $payload): void
    {
        $call = $this->current($conversation);
        if (($call['status'] ?? null) !== 'active') {
            throw new ApiException(409, 'CALL_NOT_ACTIVE', 'There is no active call.');
        }

        $toUserId = $call['caller']['id'] === $from->id ? $call['callee']['id'] : $call['caller']['id'];

        event(new CallSignal($conversation->id, $from->id, $toUserId, $type, $payload));
    }

    /** @return array<string, mixed> */
    private function ringing(Conversation $conversation): array
    {
        $call = $this->current($conversation);
        if (($call['status'] ?? null) !== 'ringing') {
            throw new ApiException(409, 'CALL_NOT_RINGING', 'There is no incoming call.');
        }

        return $call;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function locked(Conversation $conversation, callable $callback): mixed
    {
        return Cache::lock($this->key($conversation).':lock', 5)->block(3, $callback);
    }

    private function key(Conversation $conversation): string
    {
        return 'helpdesk-call:'.$conversation->id;
    }
}
