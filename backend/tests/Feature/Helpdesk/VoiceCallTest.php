<?php

namespace Tests\Feature\Helpdesk;

use App\Enums\ConversationStatus;
use App\Events\Helpdesk\CallSignal;
use App\Events\Helpdesk\CallUpdated;
use App\Models\AuditLog;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Events\ActsAsApiUser;
use Tests\TestCase;

class VoiceCallTest extends TestCase
{
    use ActsAsApiUser, RefreshDatabase;

    public function test_the_assigned_agent_starts_a_ringing_call(): void
    {
        Event::fake([CallUpdated::class, CallSignal::class]);
        [$conversation, $agent] = $this->conversationWithAgent();

        $this->postJson($this->callUrl($conversation), [], $this->authHeaders($agent))
            ->assertCreated()
            ->assertJsonPath('data.conversation_id', $conversation->id)
            ->assertJsonPath('data.status', 'ringing')
            ->assertJsonPath('data.caller.id', $agent->id)
            ->assertJsonPath('data.callee.id', $conversation->user_id)
            ->assertJsonPath('data.answered_at', null)
            ->assertJsonPath('data.ended_at', null);

        Event::assertDispatched(CallUpdated::class, fn (CallUpdated $event) => collect($event->broadcastOn())
            ->pluck('name')->sort()->values()->all() === collect(["private-user.{$agent->id}", "private-user.{$conversation->user_id}"])
            ->sort()->values()->all());

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'call.started', 'user_id' => $agent->id, 'entity_id' => $conversation->id,
        ]);
    }

    public function test_only_the_assigned_agent_can_start_a_call(): void
    {
        [$conversation] = $this->conversationWithAgent();

        $this->postJson($this->callUrl($conversation), [], $this->authHeaders($conversation->user))
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');

        $this->postJson($this->callUrl($conversation), [], $this->authHeaders(User::factory()->agent()->create()))
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');

        $this->postJson($this->callUrl($conversation), [], $this->authHeaders(User::factory()->create()))
            ->assertNotFound()
            ->assertJsonPath('code', 'NOT_FOUND');

        $this->assertDatabaseMissing('audit_logs', ['action' => 'call.started']);
    }

    public function test_a_call_needs_a_conversation_with_an_agent(): void
    {
        $agent = User::factory()->agent()->create();
        $conversation = Conversation::factory()->create([
            'status' => ConversationStatus::Closed, 'agent_id' => $agent->id, 'closed_at' => now(),
        ]);

        $this->postJson($this->callUrl($conversation), [], $this->authHeaders($agent))
            ->assertStatus(409)
            ->assertJsonPath('code', 'CONVERSATION_NOT_ACTIVE');
    }

    public function test_only_one_call_can_run_per_conversation(): void
    {
        [$conversation, $agent] = $this->conversationWithAgent();
        $headers = $this->authHeaders($agent);

        $this->postJson($this->callUrl($conversation), [], $headers)->assertCreated();

        $this->postJson($this->callUrl($conversation), [], $headers)
            ->assertStatus(409)
            ->assertJsonPath('code', 'CALL_IN_PROGRESS');
    }

    public function test_participants_see_the_call_and_others_do_not(): void
    {
        [$conversation, $agent] = $this->conversationWithAgent();

        $this->getJson($this->callUrl($conversation), $this->authHeaders($agent))
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->postJson($this->callUrl($conversation), [], $this->authHeaders($agent))->assertCreated();

        $this->getJson($this->callUrl($conversation), $this->authHeaders($agent))
            ->assertOk()
            ->assertJsonPath('data.status', 'ringing');

        $this->getJson($this->callUrl($conversation), $this->authHeaders($conversation->user))
            ->assertOk()
            ->assertJsonPath('data.status', 'ringing')
            ->assertJsonPath('data.caller.id', $agent->id);

        $this->getJson($this->callUrl($conversation), $this->authHeaders(User::factory()->agent()->create()))
            ->assertForbidden();

        $this->getJson($this->callUrl($conversation), $this->authHeaders(User::factory()->create()))
            ->assertNotFound();
    }

    public function test_the_owner_accepts_a_ringing_call(): void
    {
        Event::fake([CallUpdated::class, CallSignal::class]);
        [$conversation, $agent] = $this->conversationWithAgent();
        $this->postJson($this->callUrl($conversation), [], $this->authHeaders($agent))->assertCreated();

        $this->postJson($this->callUrl($conversation, 'accept'), [], $this->authHeaders($agent))
            ->assertForbidden();

        $this->postJson($this->callUrl($conversation, 'accept'), [], $this->authHeaders(User::factory()->create()))
            ->assertNotFound();

        $response = $this->postJson($this->callUrl($conversation, 'accept'), [], $this->authHeaders($conversation->user))
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->assertNotNull($response->json('data.answered_at'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'call.accepted', 'user_id' => $conversation->user_id, 'entity_id' => $conversation->id,
        ]);
        Event::assertDispatchedTimes(CallUpdated::class, 2);
    }

    public function test_accepting_without_a_ringing_call_conflicts(): void
    {
        [$conversation, $agent] = $this->conversationWithAgent();
        $owner = $this->authHeaders($conversation->user);

        $this->postJson($this->callUrl($conversation, 'accept'), [], $owner)
            ->assertStatus(409)
            ->assertJsonPath('code', 'CALL_NOT_RINGING');

        $this->postJson($this->callUrl($conversation), [], $this->authHeaders($agent))->assertCreated();
        $this->postJson($this->callUrl($conversation, 'accept'), [], $this->authHeaders($conversation->user))->assertOk();

        $this->postJson($this->callUrl($conversation, 'accept'), [], $this->authHeaders($conversation->user))
            ->assertStatus(409)
            ->assertJsonPath('code', 'CALL_NOT_RINGING');
    }

    public function test_the_owner_declines_a_ringing_call(): void
    {
        [$conversation, $agent] = $this->conversationWithAgent();
        $this->postJson($this->callUrl($conversation), [], $this->authHeaders($agent))->assertCreated();

        $this->postJson($this->callUrl($conversation, 'decline'), [], $this->authHeaders($agent))
            ->assertForbidden();

        $this->postJson($this->callUrl($conversation, 'decline'), [], $this->authHeaders($conversation->user))
            ->assertOk()
            ->assertJsonPath('data.status', 'declined');

        $this->getJson($this->callUrl($conversation), $this->authHeaders($agent))
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'call.declined', 'user_id' => $conversation->user_id, 'entity_id' => $conversation->id,
        ]);

        $this->postJson($this->callUrl($conversation, 'decline'), [], $this->authHeaders($conversation->user))
            ->assertStatus(409)
            ->assertJsonPath('code', 'CALL_NOT_RINGING');

        // A declined call frees the slot for a new one.
        $this->postJson($this->callUrl($conversation), [], $this->authHeaders($agent))->assertCreated();
    }

    public function test_the_agent_ends_an_active_call(): void
    {
        [$conversation, $agent] = $this->conversationWithAgent();
        $this->startActiveCall($conversation, $agent);
        $this->travel(5)->seconds();

        $this->postJson($this->callUrl($conversation, 'end'), [], $this->authHeaders($agent))
            ->assertNoContent();

        $this->getJson($this->callUrl($conversation), $this->authHeaders($conversation->user))
            ->assertOk()
            ->assertJsonPath('data', null);

        $audit = $this->auditEntry('call.ended', $conversation);
        $this->assertSame($agent->id, $audit->user_id);
        $this->assertSame('hangup', $audit->metadata['reason']);
        $this->assertIsInt($audit->metadata['duration_seconds']);
        $this->assertGreaterThanOrEqual(5, $audit->metadata['duration_seconds']);
    }

    public function test_the_owner_ends_a_ringing_call_with_a_reason(): void
    {
        Event::fake([CallUpdated::class, CallSignal::class]);
        [$conversation, $agent] = $this->conversationWithAgent();
        $this->postJson($this->callUrl($conversation), [], $this->authHeaders($agent))->assertCreated();

        $this->postJson($this->callUrl($conversation, 'end'), ['reason' => 'timeout'], $this->authHeaders($conversation->user))
            ->assertNoContent();

        $this->getJson($this->callUrl($conversation), $this->authHeaders($agent))
            ->assertOk()
            ->assertJsonPath('data', null);

        $audit = $this->auditEntry('call.ended', $conversation);
        $this->assertSame('timeout', $audit->metadata['reason']);
        $this->assertArrayNotHasKey('duration_seconds', $audit->metadata);

        Event::assertDispatched(CallUpdated::class, fn (CallUpdated $event) => $event->broadcastWith()['call']['status'] === 'ended');
    }

    public function test_ending_without_a_call_is_idempotent(): void
    {
        [$conversation, $agent] = $this->conversationWithAgent();

        $this->postJson($this->callUrl($conversation, 'end'), [], $this->authHeaders($agent))->assertNoContent();
        $this->postJson($this->callUrl($conversation, 'end'), [], $this->authHeaders($conversation->user))->assertNoContent();

        $this->assertDatabaseMissing('audit_logs', ['action' => 'call.ended']);
    }

    public function test_ending_validates_the_reason_and_the_participant(): void
    {
        [$conversation, $agent] = $this->conversationWithAgent();
        $this->postJson($this->callUrl($conversation), [], $this->authHeaders($agent))->assertCreated();

        $this->postJson($this->callUrl($conversation, 'end'), ['reason' => 'bored'], $this->authHeaders($agent))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);

        $this->postJson($this->callUrl($conversation, 'end'), [], $this->authHeaders(User::factory()->agent()->create()))
            ->assertForbidden();

        $this->postJson($this->callUrl($conversation, 'end'), [], $this->authHeaders(User::factory()->create()))
            ->assertNotFound();

        $this->getJson($this->callUrl($conversation), $this->authHeaders($agent))
            ->assertOk()
            ->assertJsonPath('data.status', 'ringing');
    }

    public function test_signals_are_relayed_only_to_the_other_participant(): void
    {
        Event::fake([CallUpdated::class, CallSignal::class]);
        [$conversation, $agent] = $this->conversationWithAgent();
        $this->startActiveCall($conversation, $agent);
        $payload = ['type' => 'offer', 'sdp' => "v=0\r\na=group:BUNDLE 0\r\n"];

        $this->postJson($this->callUrl($conversation, 'signal'), ['type' => 'offer', 'payload' => $payload], $this->authHeaders($agent))
            ->assertNoContent();

        $this->postJson($this->callUrl($conversation, 'signal'), [
            'type' => 'answer', 'payload' => ['type' => 'answer', 'sdp' => 'v=0'],
        ], $this->authHeaders($conversation->user))->assertNoContent();

        Event::assertDispatchedTimes(CallSignal::class, 2);
        Event::assertDispatched(CallSignal::class, function (CallSignal $event) use ($conversation, $agent, $payload) {
            $channels = collect($event->broadcastOn())->pluck('name')->all();
            $data = $event->broadcastWith();

            return $channels === ["private-user.{$conversation->user_id}"]
                && $data['conversation_id'] === $conversation->id
                && $data['from_user_id'] === $agent->id
                && $data['type'] === 'offer'
                && $data['payload'] === $payload;
        });
        Event::assertDispatched(CallSignal::class, fn (CallSignal $event) => collect($event->broadcastOn())
            ->pluck('name')->all() === ["private-user.{$agent->id}"]
            && $event->broadcastWith()['type'] === 'answer');
    }

    public function test_signals_need_an_active_call(): void
    {
        Event::fake([CallUpdated::class, CallSignal::class]);
        [$conversation, $agent] = $this->conversationWithAgent();
        $body = ['type' => 'ice', 'payload' => ['candidate' => 'candidate:1']];

        $this->postJson($this->callUrl($conversation, 'signal'), $body, $this->authHeaders($agent))
            ->assertStatus(409)
            ->assertJsonPath('code', 'CALL_NOT_ACTIVE');

        $this->postJson($this->callUrl($conversation), [], $this->authHeaders($agent))->assertCreated();

        $this->postJson($this->callUrl($conversation, 'signal'), $body, $this->authHeaders($agent))
            ->assertStatus(409)
            ->assertJsonPath('code', 'CALL_NOT_ACTIVE');

        Event::assertNotDispatched(CallSignal::class);
    }

    public function test_signals_from_outsiders_are_rejected(): void
    {
        Event::fake([CallUpdated::class, CallSignal::class]);
        [$conversation, $agent] = $this->conversationWithAgent();
        $this->startActiveCall($conversation, $agent);
        $body = ['type' => 'ice', 'payload' => ['candidate' => 'candidate:1']];

        $this->postJson($this->callUrl($conversation, 'signal'), $body, $this->authHeaders(User::factory()->create()))
            ->assertNotFound();

        $this->postJson($this->callUrl($conversation, 'signal'), $body, $this->authHeaders(User::factory()->agent()->create()))
            ->assertForbidden();

        Event::assertNotDispatched(CallSignal::class);
    }

    public function test_signals_are_validated(): void
    {
        Event::fake([CallUpdated::class, CallSignal::class]);
        [$conversation, $agent] = $this->conversationWithAgent();
        $this->startActiveCall($conversation, $agent);
        $headers = $this->authHeaders($agent);

        $this->postJson($this->callUrl($conversation, 'signal'), ['type' => 'hello', 'payload' => ['a' => 1]], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type']);

        $this->postJson($this->callUrl($conversation, 'signal'), ['type' => 'ice', 'payload' => 'text'], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payload']);

        $this->postJson($this->callUrl($conversation, 'signal'), [
            'type' => 'offer', 'payload' => ['sdp' => str_repeat('a', 16_400)],
        ], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payload']);

        Event::assertNotDispatched(CallSignal::class);
    }

    public function test_closing_the_conversation_ends_the_call(): void
    {
        [$conversation, $agent] = $this->conversationWithAgent();
        $this->startActiveCall($conversation, $agent);

        $this->postJson("/api/agent/conversations/{$conversation->id}/close", [], $this->authHeaders($agent))
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');

        $this->getJson($this->callUrl($conversation), $this->authHeaders($conversation->user))
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertSame('conversation_closed', $this->auditEntry('call.ended', $conversation)->metadata['reason']);
    }

    /** @return array{0: Conversation, 1: User} a with_agent conversation and its assigned agent */
    private function conversationWithAgent(): array
    {
        $agent = User::factory()->agent()->create();
        $conversation = Conversation::factory()->create(['status' => ConversationStatus::WithAgent, 'agent_id' => $agent->id]);

        return [$conversation, $agent];
    }

    private function startActiveCall(Conversation $conversation, User $agent): void
    {
        $this->postJson($this->callUrl($conversation), [], $this->authHeaders($agent))->assertCreated();
        $this->postJson($this->callUrl($conversation, 'accept'), [], $this->authHeaders($conversation->user))->assertOk();
    }

    private function callUrl(Conversation $conversation, ?string $action = null): string
    {
        return "/api/helpdesk/conversations/{$conversation->id}/call".($action ? "/{$action}" : '');
    }

    private function auditEntry(string $action, Conversation $conversation): AuditLog
    {
        return AuditLog::query()
            ->where('action', $action)
            ->where('entity_id', $conversation->id)
            ->latest('id')
            ->firstOrFail();
    }
}
