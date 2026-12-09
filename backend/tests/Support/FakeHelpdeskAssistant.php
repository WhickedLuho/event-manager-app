<?php

namespace Tests\Support;

use App\Contracts\HelpdeskAssistant;
use App\Models\Conversation;
use App\Services\Helpdesk\AssistantReply;
use Throwable;

/** Test double of the helpdesk bot: returns a fixed reply or throws. */
class FakeHelpdeskAssistant implements HelpdeskAssistant
{
    /** @var list<int> ids of the conversations the bot was asked about */
    public array $asked = [];

    public function __construct(private readonly AssistantReply|Throwable $result = new AssistantReply('Fake answer.', false)) {}

    public function reply(Conversation $conversation): AssistantReply
    {
        $this->asked[] = $conversation->id;

        if ($this->result instanceof Throwable) {
            throw $this->result;
        }

        return $this->result;
    }
}
