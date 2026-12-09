<?php

namespace App\Services\Helpdesk;

use App\Ai\Agents\HelpdeskAgent;
use App\Contracts\HelpdeskAssistant;
use App\Enums\MessageSenderType;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Collection;
use Laravel\Ai\Messages\Message as AiMessage;
use Laravel\Ai\Messages\MessageRole;
use Laravel\Ai\Responses\StructuredAgentResponse;
use RuntimeException;
use UnexpectedValueException;

/**
 * Helpdesk bot via the Laravel AI SDK. Sends only the knowledge base and the
 * last few user/bot messages of the conversation, nothing else (06. 6.6).
 */
class AiHelpdeskAssistant implements HelpdeskAssistant
{
    public function __construct(private readonly KnowledgeBase $knowledgeBase) {}

    public function reply(Conversation $conversation): AssistantReply
    {
        $provider = config('ai.default');

        if (blank(config("ai.providers.{$provider}.key"))) {
            throw new RuntimeException("API key of AI provider [{$provider}] is not configured.");
        }

        $messages = $this->recentMessages($conversation);
        $question = $messages->pop();

        if ($question?->sender_type !== MessageSenderType::User) {
            throw new UnexpectedValueException('The conversation does not end with a user message.');
        }

        $history = $messages
            ->map(fn (Message $message) => new AiMessage(
                $message->sender_type === MessageSenderType::User ? MessageRole::User : MessageRole::Assistant,
                $message->body,
            ))
            ->values()
            ->all();

        $response = (new HelpdeskAgent($this->knowledgeBase->text(), $history))->prompt($question->body);

        return $this->toReply($response);
    }

    /** @return Collection<int, Message> oldest first */
    private function recentMessages(Conversation $conversation): Collection
    {
        // System notices and agent messages are not part of the bot dialogue.
        return $conversation->messages()
            ->whereIn('sender_type', [MessageSenderType::User->value, MessageSenderType::Bot->value])
            ->latest('id')
            ->limit(config('helpdesk.ai.history_limit'))
            ->get()
            ->reverse()
            ->values();
    }

    private function toReply(mixed $response): AssistantReply
    {
        $data = $response instanceof StructuredAgentResponse ? $response->structured : null;
        $answer = is_array($data) && is_string($data['answer'] ?? null) ? trim($data['answer']) : '';

        if ($answer === '' || ! is_bool($data['handover'] ?? null)) {
            throw new UnexpectedValueException('The AI provider returned an invalid structured answer.');
        }

        return new AssistantReply($answer, $data['handover']);
    }
}
