<?php

namespace App\Enums;

enum ConversationStatus: string
{
    case Bot = 'bot';
    case WaitingForAgent = 'waiting_for_agent';
    case WithAgent = 'with_agent';
    case Closed = 'closed';
}
