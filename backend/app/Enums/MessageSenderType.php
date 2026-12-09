<?php

namespace App\Enums;

enum MessageSenderType: string
{
    case User = 'user';
    case Bot = 'bot';
    case Agent = 'agent';
    case System = 'system';
}
