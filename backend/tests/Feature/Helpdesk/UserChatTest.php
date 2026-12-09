<?php

namespace Tests\Feature\Helpdesk;

use App\Contracts\HelpdeskAssistant;
use App\Enums\ConversationStatus;
use App\Enums\MessageSenderType;
use App\Jobs\GenerateBotReply;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Helpdesk\HelpdeskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Events\ActsAsApiUser;
use Tests\Support\FakeHelpdeskAssistant;
use Tests\TestCase;

class UserChatTest extends TestCase
{
    use ActsAsApiUser, RefreshDatabase;

    public function test_first_message_creates_a_conversation_and_queues_the_bot_reply(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        $this->postJson('/api/helpdesk/messages', ['body' => 'How do I add an event?'], $this->authHeaders($user))
            ->assertCreated()
            ->assertJsonPath('data.sender_type', 'user')
            ->assertJsonPath('data.sender_name', $user->name)
            ->assertJsonPath('data.body', 'How do I add an event?');

        $conversation = Conversation::query()->sole();
        $this->assertSame($user->id, $conversation->user_id);
        $this->assertSame(ConversationStatus::Bot, $conversation->status);
        Queue::assertPushed(GenerateBotReply::class, fn (GenerateBotReply $job) => $job->conversation->is($conversation));
    }

    public function test_the_bot_answer_arrives_through_the_queue(): void
    {
        // QUEUE_CONNECTION=sync: the job runs right after the commit.
        $this->app->instance(HelpdeskAssistant::class, new FakeHelpdeskAssistant);
        $user = User::factory()->create();

        $this->postJson('/api/helpdesk/messages', ['body' => 'Hello'], $this->authHeaders($user))->assertCreated();

        $this->assertDatabaseHas('messages', ['sender_type' => 'bot', 'body' => 'Fake answer.']);
    }

    public function test_current_conversation_is_null_or_the_open_one_with_messages(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $this->getJson('/api/helpdesk/conversation', $headers)->assertOk()->assertExactJson(['data' => null]);

        Conversation::factory()->for($user)->create(['status' => ConversationStatus::Closed, 'closed_at' => now()]);
        $open = Conversation::factory()->for($user)->create();
        Message::factory()->count(2)->for($open)->create();

        $this->getJson('/api/helpdesk/conversation', $headers)
            ->assertOk()
            ->assertJsonPath('data.id', $open->id)
            ->assertJsonPath('data.status', 'bot')
            ->assertJsonPath('data.agent', null)
            ->assertJsonCount(2, 'data.messages');
    }

    public function test_no_bot_reply_after_the_handover(): void
    {
        Queue::fake();
        $conversation = Conversation::factory()->waitingForAgent()->create();

        $this->postJson('/api/helpdesk/messages', ['body' => 'Still there?'], $this->authHeaders($conversation->user))
            ->assertCreated()
            ->assertJsonPath('data.conversation_id', $conversation->id);

        Queue::assertNotPushed(GenerateBotReply::class);
    }

    public function test_message_body_is_validated(): void
    {
        $headers = $this->authHeaders(User::factory()->create());

        $this->postJson('/api/helpdesk/messages', ['body' => ''], $headers)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_FAILED')
            ->assertJsonValidationErrors(['body']);

        $this->postJson('/api/helpdesk/messages', ['body' => str_repeat('x', 2001)], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['body']);
    }

    public function test_handover_moves_the_conversation_to_the_queue_once(): void
    {
        $conversation = Conversation::factory()->create();
        $headers = $this->authHeaders($conversation->user);

        $this->postJson("/api/helpdesk/conversations/{$conversation->id}/handover", [], $headers)
            ->assertOk()
            ->assertJsonPath('data.status', 'waiting_for_agent');

        // Idempotent: a second click changes nothing.
        $this->postJson("/api/helpdesk/conversations/{$conversation->id}/handover", [], $headers)
            ->assertOk()
            ->assertJsonPath('data.status', 'waiting_for_agent');

        $this->assertNotNull($conversation->fresh()->handed_over_at);
        $this->assertSame(1, $conversation->messages()->where('body', HelpdeskService::NOTICE_WAITING)->count());
        $this->assertDatabaseCount('audit_logs', 1);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'helpdesk.handover.requested',
            'user_id' => $conversation->user_id,
            'entity_id' => $conversation->id,
        ]);
    }

    public function test_handover_of_a_closed_conversation_is_a_conflict(): void
    {
        $conversation = Conversation::factory()->create(['status' => ConversationStatus::Closed, 'closed_at' => now()]);

        $this->postJson("/api/helpdesk/conversations/{$conversation->id}/handover", [], $this->authHeaders($conversation->user))
            ->assertStatus(409)
            ->assertJsonPath('code', 'CONVERSATION_CLOSED');
    }

    public function test_after_close_the_next_message_starts_a_new_conversation(): void
    {
        Queue::fake();
        $conversation = Conversation::factory()->create();
        $headers = $this->authHeaders($conversation->user);

        $this->postJson("/api/helpdesk/conversations/{$conversation->id}/close", [], $headers)
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');

        $this->assertNotNull($conversation->fresh()->closed_at);
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'sender_type' => 'system',
            'body' => HelpdeskService::NOTICE_CLOSED,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'helpdesk.conversation.closed', 'entity_id' => $conversation->id]);

        $newId = $this->postJson('/api/helpdesk/messages', ['body' => 'New question'], $headers)
            ->assertCreated()
            ->json('data.conversation_id');

        $this->assertNotSame($conversation->id, $newId);
        $this->assertSame(ConversationStatus::Bot, Conversation::find($newId)->status);
    }

    public function test_foreign_conversations_are_not_found(): void
    {
        $conversation = Conversation::factory()->create();
        $headers = $this->authHeaders(User::factory()->create());

        $this->getJson("/api/helpdesk/conversations/{$conversation->id}/messages", $headers)
            ->assertNotFound()
            ->assertJsonPath('code', 'NOT_FOUND');
        $this->postJson("/api/helpdesk/conversations/{$conversation->id}/handover", [], $headers)->assertNotFound();
        $this->postJson("/api/helpdesk/conversations/{$conversation->id}/close", [], $headers)->assertNotFound();

        $this->assertSame(ConversationStatus::Bot, $conversation->fresh()->status);
    }

    public function test_agents_get_404_for_foreign_conversations_on_the_user_endpoints_too(): void
    {
        $conversation = Conversation::factory()->create();

        $this->postJson("/api/helpdesk/conversations/{$conversation->id}/close", [], $this->authHeaders(User::factory()->agent()->create()))
            ->assertNotFound();
    }

    public function test_messages_can_be_resynced_after_an_id(): void
    {
        $conversation = Conversation::factory()->create();
        [$first, $second, $third] = Message::factory()->count(3)->for($conversation)->create();
        $headers = $this->authHeaders($conversation->user);

        $this->getJson("/api/helpdesk/conversations/{$conversation->id}/messages?after_id={$first->id}", $headers)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('data.1.id', $third->id);

        $this->getJson("/api/helpdesk/conversations/{$conversation->id}/messages", $headers)
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $this->getJson("/api/helpdesk/conversations/{$conversation->id}/messages?after_id=abc", $headers)
            ->assertUnprocessable();
    }

    public function test_messages_are_rate_limited_per_user(): void
    {
        Queue::fake();
        $headers = $this->authHeaders(User::factory()->create());

        for ($i = 1; $i <= 10; $i++) {
            $this->postJson('/api/helpdesk/messages', ['body' => "Message {$i}"], $headers)->assertCreated();
        }

        $this->postJson('/api/helpdesk/messages', ['body' => 'One too many'], $headers)
            ->assertStatus(429)
            ->assertJsonPath('code', 'RATE_LIMITED')
            ->assertHeader('Retry-After');

        $this->assertSame(10, Message::query()->where('sender_type', MessageSenderType::User->value)->count());
    }

    public function test_initial_password_must_be_changed_first(): void
    {
        $headers = $this->authHeaders(User::factory()->mustChangePassword()->create());

        $this->postJson('/api/helpdesk/messages', ['body' => 'Hi'], $headers)
            ->assertForbidden()
            ->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');
        $this->getJson('/api/helpdesk/conversation', $headers)->assertForbidden();
    }

    public function test_guests_are_rejected(): void
    {
        $this->getJson('/api/helpdesk/conversation')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
    }
}
