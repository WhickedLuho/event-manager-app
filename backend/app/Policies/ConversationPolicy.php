<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * User endpoints: only the owner, others get 404.
 * Agent endpoints (behind the agent middleware): every agent may read every
 * conversation, but only the assigned agent may write into it.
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

    // Voice calls: other agents get 403 (they may see every conversation), other users 404.

    public function startCall(User $user, Conversation $conversation): Response
    {
        if (! $user->isAgent()) {
            return $conversation->user_id === $user->id
                ? Response::deny('Only the agent can start a call.')
                : Response::denyAsNotFound();
        }

        return $conversation->agent_id === $user->id
            ? Response::allow()
            : Response::deny('Only the assigned agent can call the customer.');
    }

    public function answerCall(User $user, Conversation $conversation): Response
    {
        if ($conversation->user_id === $user->id) {
            return Response::allow();
        }

        return $user->isAgent() ? Response::deny('Only the customer can answer the call.') : Response::denyAsNotFound();
    }

    public function joinCall(User $user, Conversation $conversation): Response
    {
        if ($conversation->user_id === $user->id || ($user->isAgent() && $conversation->agent_id === $user->id)) {
            return Response::allow();
        }

        return $user->isAgent() ? Response::deny('Only the participants can use this call.') : Response::denyAsNotFound();
    }
}
