<?php

namespace App\Services\Helpdesk;

/** Structured answer of the helpdesk bot: {answer, handover} (06. 6.2). */
final readonly class AssistantReply
{
    public function __construct(
        public string $answer,
        public bool $handover,
    ) {}
}
