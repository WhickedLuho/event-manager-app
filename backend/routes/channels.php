<?php

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// Private channels of the helpdesk (06. 6.5); authorised via POST /api/broadcasting/auth with the JWT.

Broadcast::channel('conversation.{conversation}', function (User $user, Conversation $conversation) {
    return $user->isAgent() || $conversation->user_id === $user->id;
});

Broadcast::channel('helpdesk.agents', function (User $user) {
    return $user->isAgent();
});
