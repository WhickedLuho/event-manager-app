<?php

namespace App\Contracts;

use App\Models\Conversation;
use App\Services\Helpdesk\AssistantReply;

/**
 * The helpdesk bot behind a small interface, so the AI provider stays swappable
 * and tests run with a fake (D-09, S-11). Implementations throw on any failure.
 */
interface HelpdeskAssistant
{
    public function reply(Conversation $conversation): AssistantReply;
}
