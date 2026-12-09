<?php

namespace Tests\Feature\Helpdesk;

use App\Ai\Agents\HelpdeskAgent;
use App\Contracts\HelpdeskAssistant;
use App\Enums\ConversationStatus;
use App\Enums\MessageSenderType;
use App\Jobs\GenerateBotReply;
use App\Models\Conversation;
use App\Models\KnowledgeArticle;
use App\Models\Message;
use App\Services\Helpdesk\AiHelpdeskAssistant;
use App\Services\Helpdesk\AssistantReply;
use App\Services\Helpdesk\HelpdeskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Prompts\AgentPrompt;
use RuntimeException;
use Tests\Support\FakeHelpdeskAssistant;
use Tests\TestCase;

class BotReplyTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_bot_answer_is_stored(): void
    {
        $assistant = $this->fakeAssistant(new AssistantReply('Click New event.', false));
        $conversation = $this->conversationWithQuestion();

        GenerateBotReply::dispatchSync($conversation);

        $this->assertSame([$conversation->id], $assistant->asked);
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'sender_type' => 'bot',
            'sender_id' => null,
            'body' => 'Click New event.',
        ]);
        $this->assertSame(ConversationStatus::Bot, $conversation->fresh()->status);
    }

    public function test_a_handover_answer_moves_the_conversation_to_the_queue(): void
    {
        $this->fakeAssistant(new AssistantReply('I will connect you with an agent.', true));
        $conversation = $this->conversationWithQuestion('I want to talk to a human.');

        GenerateBotReply::dispatchSync($conversation);

        $conversation->refresh();
        $this->assertSame(ConversationStatus::WaitingForAgent, $conversation->status);
        $this->assertNotNull($conversation->handed_over_at);
        $this->assertSame(
            ['user', 'bot', 'system'],
            $conversation->messages()->orderBy('id')->get()->map(fn (Message $message) => $message->sender_type->value)->all(),
        );
        $this->assertDatabaseHas('messages', ['sender_type' => 'system', 'body' => HelpdeskService::NOTICE_WAITING]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'helpdesk.handover.requested',
            'user_id' => null,
            'entity_id' => $conversation->id,
        ]);
    }

    public function test_an_ai_failure_becomes_a_neutral_system_notice(): void
    {
        Log::spy();
        $this->fakeAssistant(new RuntimeException('Quota exceeded for key AIza-secret'));
        $conversation = $this->conversationWithQuestion();

        GenerateBotReply::dispatchSync($conversation);

        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'sender_type' => 'system',
            'body' => HelpdeskService::NOTICE_ASSISTANT_UNAVAILABLE,
        ]);
        $this->assertDatabaseMissing('messages', ['sender_type' => 'bot']);
        $this->assertSame(0, Message::query()->where('body', 'like', '%Quota%')->count());
        // No automatic handover: the user decides.
        $this->assertSame(ConversationStatus::Bot, $conversation->fresh()->status);
        Log::shouldHaveReceived('error')->once();
    }

    public function test_no_answer_once_the_conversation_left_the_bot(): void
    {
        $assistant = $this->fakeAssistant();
        $conversation = $this->conversationWithQuestion();
        $conversation->update(['status' => ConversationStatus::WaitingForAgent]);

        GenerateBotReply::dispatchSync($conversation);

        $this->assertSame([], $assistant->asked);
        $this->assertDatabaseMissing('messages', ['sender_type' => 'bot']);
    }

    public function test_a_burst_of_messages_gets_one_answer(): void
    {
        $assistant = $this->fakeAssistant();
        $conversation = $this->conversationWithQuestion('First');
        Message::factory()->for($conversation)->create(['body' => 'Second']);

        GenerateBotReply::dispatchSync($conversation);
        GenerateBotReply::dispatchSync($conversation);

        $this->assertCount(1, $assistant->asked);
        $this->assertSame(1, $conversation->messages()->where('sender_type', MessageSenderType::Bot->value)->count());
    }

    public function test_the_sdk_assistant_sends_the_knowledge_base_and_the_question(): void
    {
        config(['ai.default' => 'gemini', 'ai.providers.gemini.key' => 'test-key']);
        KnowledgeArticle::create(['slug' => 'events', 'title' => 'Managing events', 'content' => 'Click New event.']);
        HelpdeskAgent::fake([['answer' => 'Click New event.', 'handover' => false]]);
        $conversation = $this->conversationWithQuestion('How do I add an event?');

        $reply = app(AiHelpdeskAssistant::class)->reply($conversation);

        $this->assertSame('Click New event.', $reply->answer);
        $this->assertFalse($reply->handover);
        HelpdeskAgent::assertPrompted(fn (AgentPrompt $prompt) => $prompt->prompt === 'How do I add an event?'
            && str_contains((string) $prompt->agent->instructions(), 'Managing events'));
    }

    public function test_the_sdk_assistant_fails_without_an_api_key(): void
    {
        config(['ai.default' => 'gemini', 'ai.providers.gemini.key' => null]);

        $this->expectException(RuntimeException::class);

        app(AiHelpdeskAssistant::class)->reply($this->conversationWithQuestion());
    }

    private function fakeAssistant(AssistantReply|\Throwable|null $result = null): FakeHelpdeskAssistant
    {
        $assistant = $result ? new FakeHelpdeskAssistant($result) : new FakeHelpdeskAssistant;
        $this->app->instance(HelpdeskAssistant::class, $assistant);

        return $assistant;
    }

    private function conversationWithQuestion(string $question = 'How do I add an event?'): Conversation
    {
        $conversation = Conversation::factory()->create();
        Message::factory()->for($conversation)->create([
            'sender_type' => MessageSenderType::User,
            'sender_id' => $conversation->user_id,
            'body' => $question,
        ]);

        return $conversation;
    }
}
