<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * User endpoints: only the owner, others get 404 (D-45).
 * Agent endpoints (behind the agent middleware): every agent may read every
 * conversation, but only the assigned agent may write into it (06. 6.3).
 */
class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): Response
    {
        return $conversation->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function reply(User $agent, Conversation $conversation): Response
    {
        return $conversation->agent_id === $agent->id
            ? Response::allow()
            : Response::deny('Only the assigned agent can reply.');
    }

    /** Unassigned conversations (e.g. spam in the queue) may be closed by any agent. */
    public function closeAsAgent(User $agent, Conversation $conversation): Response
    {
        return $conversation->agent_id === null || $conversation->agent_id === $agent->id
            ? Response::allow()
            : Response::deny('Only the assigned agent can close this conversation.');
    }
}
