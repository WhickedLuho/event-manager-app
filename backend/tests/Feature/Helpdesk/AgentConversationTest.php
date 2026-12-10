<?php

namespace Tests\Feature\Helpdesk;

use App\Enums\ConversationStatus;
use App\Events\Helpdesk\ConversationUpdated;
use App\Events\Helpdesk\MessageCreated;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Events\ActsAsApiUser;
use Tests\TestCase;

class AgentConversationTest extends TestCase
{
    use ActsAsApiUser, RefreshDatabase;

    public function test_agent_endpoints_are_forbidden_for_users(): void
    {
        $conversation = Conversation::factory()->waitingForAgent()->create();
        $headers = $this->authHeaders($conversation->user);

        $this->getJson('/api/agent/conversations', $headers)->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
        $this->getJson("/api/agent/conversations/{$conversation->id}", $headers)->assertForbidden();
        $this->postJson("/api/agent/conversations/{$conversation->id}/claim", [], $headers)->assertForbidden();
        $this->postJson("/api/agent/conversations/{$conversation->id}/messages", ['body' => 'x'], $headers)->assertForbidden();
        $this->postJson("/api/agent/conversations/{$conversation->id}/close", [], $headers)->assertForbidden();

        $this->assertSame(ConversationStatus::WaitingForAgent, $conversation->fresh()->status);
    }

    public function test_agents_list_all_conversations_newest_first_and_filter_by_status(): void
    {
        $waiting = Conversation::factory()->waitingForAgent()->create(['handed_over_at' => now()->subMinutes(3)]);
        Message::factory()->for($waiting)->create(['body' => 'I need help with my password']);
        Conversation::factory()->create();
        $closed = Conversation::factory()->create(['status' => ConversationStatus::Closed, 'closed_at' => now()]);
        $headers = $this->authHeaders(User::factory()->agent()->create());

        $this->getJson('/api/agent/conversations', $headers)
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', $closed->id)
            ->assertJsonPath('meta.total', 3);

        $response = $this->getJson('/api/agent/conversations?status=waiting_for_agent', $headers)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $waiting->id)
            ->assertJsonPath('data.0.user.name', $waiting->user->name)
            ->assertJsonPath('data.0.last_message.preview', 'I need help with my password');

        $this->assertGreaterThanOrEqual(180, $response->json('data.0.waiting_seconds'));

        $this->getJson('/api/agent/conversations?status=unknown', $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    public function test_agents_can_list_only_their_own_conversations(): void
    {
        $agent = User::factory()->agent()->create();
        $mine = Conversation::factory()->create(['status' => ConversationStatus::WithAgent, 'agent_id' => $agent->id]);
        Conversation::factory()->create(['status' => ConversationStatus::WithAgent, 'agent_id' => User::factory()->agent()->create()->id]);
        Conversation::factory()->waitingForAgent()->create();

        $this->getJson('/api/agent/conversations?mine=1', $this->authHeaders($agent))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id)
            ->assertJsonPath('data.0.agent.id', $agent->id);
    }

    public function test_agents_see_a_conversation_with_its_messages(): void
    {
        $conversation = Conversation::factory()->waitingForAgent()->create();
        Message::factory()->count(2)->for($conversation)->create();

        $this->getJson("/api/agent/conversations/{$conversation->id}", $this->authHeaders(User::factory()->agent()->create()))
            ->assertOk()
            ->assertJsonPath('data.user.id', $conversation->user_id)
            ->assertJsonCount(2, 'data.messages');
    }

    public function test_a_conversation_can_be_claimed_only_once(): void
    {
        Event::fake([ConversationUpdated::class, MessageCreated::class]);
        $conversation = Conversation::factory()->waitingForAgent()->create();
        $first = User::factory()->agent()->create(['name' => 'Alice Agent']);
        $second = User::factory()->agent()->create();

        $this->postJson("/api/agent/conversations/{$conversation->id}/claim", [], $this->authHeaders($first))
            ->assertOk()
            ->assertJsonPath('data.status', 'with_agent')
            ->assertJsonPath('data.agent.id', $first->id);

        $this->postJson("/api/agent/conversations/{$conversation->id}/claim", [], $this->authHeaders($second))
            ->assertStatus(409)
            ->assertJsonPath('code', 'CONVERSATION_ALREADY_CLAIMED');

        $this->assertSame($first->id, $conversation->fresh()->agent_id);
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'sender_type' => 'system',
            'body' => 'Alice Agent joined the conversation.',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'helpdesk.agent.assigned', 'user_id' => $first->id]);

        Event::assertDispatchedTimes(ConversationUpdated::class, 1);
        Event::assertDispatched(ConversationUpdated::class, fn (ConversationUpdated $event) => collect($event->broadcastOn())
            ->pluck('name')->all() === ["private-conversation.{$conversation->id}", 'private-helpdesk.agents']);
    }

    public function test_only_waiting_conversations_can_be_claimed(): void
    {
        $conversation = Conversation::factory()->create();

        $this->postJson("/api/agent/conversations/{$conversation->id}/claim", [], $this->authHeaders(User::factory()->agent()->create()))
            ->assertStatus(409)
            ->assertJsonPath('code', 'CONVERSATION_NOT_WAITING');
    }

    public function test_only_the_assigned_agent_can_reply(): void
    {
        $agent = User::factory()->agent()->create();
        $conversation = Conversation::factory()->create(['status' => ConversationStatus::WithAgent, 'agent_id' => $agent->id]);

        $this->postJson("/api/agent/conversations/{$conversation->id}/messages", ['body' => 'Hi'], $this->authHeaders(User::factory()->agent()->create()))
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');

        $this->postJson("/api/agent/conversations/{$conversation->id}/messages", ['body' => 'How can I help?'], $this->authHeaders($agent))
            ->assertCreated()
            ->assertJsonPath('data.sender_type', 'agent')
            ->assertJsonPath('data.sender_name', $agent->name);
    }

    public function test_agents_cannot_reply_to_a_closed_conversation(): void
    {
        $agent = User::factory()->agent()->create();
        $conversation = Conversation::factory()->create([
            'status' => ConversationStatus::Closed, 'agent_id' => $agent->id, 'closed_at' => now(),
        ]);

        $this->postJson("/api/agent/conversations/{$conversation->id}/messages", ['body' => 'Hi'], $this->authHeaders($agent))
            ->assertStatus(409)
            ->assertJsonPath('code', 'CONVERSATION_NOT_ACTIVE');
    }

    public function test_the_assigned_agent_closes_the_conversation(): void
    {
        $agent = User::factory()->agent()->create();
        $conversation = Conversation::factory()->create(['status' => ConversationStatus::WithAgent, 'agent_id' => $agent->id]);

        $this->postJson("/api/agent/conversations/{$conversation->id}/close", [], $this->authHeaders(User::factory()->agent()->create()))
            ->assertForbidden();

        $this->postJson("/api/agent/conversations/{$conversation->id}/close", [], $this->authHeaders($agent))
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');

        $this->assertDatabaseHas('audit_logs', ['action' => 'helpdesk.conversation.closed', 'user_id' => $agent->id]);
    }
}
