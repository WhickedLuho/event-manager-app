<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Users reach only their own events; nobody else's, agents included (D-25).
 * Foreign events answer 404, so their existence is not revealed (D-45).
 */
class EventPolicy
{
    public function view(User $user, Event $event): Response
    {
        return $this->owns($user, $event);
    }

    public function update(User $user, Event $event): Response
    {
        return $this->owns($user, $event);
    }

    public function delete(User $user, Event $event): Response
    {
        return $this->owns($user, $event);
    }

    private function owns(User $user, Event $event): Response
    {
        return $event->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
