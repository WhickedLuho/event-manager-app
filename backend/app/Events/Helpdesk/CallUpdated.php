<?php

namespace App\Events\Helpdesk;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Call state change (ringing, active, declined, ended), sent to both parties right away, not via the queue. */
class CallUpdated implements ShouldBroadcastNow
{
    use Dispatchable;

    /** @param array<string, mixed> $call */
    public function __construct(public array $call) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('user.'.$this->call['caller']['id']),
            new PrivateChannel('user.'.$this->call['callee']['id']),
        ];
    }

    public function broadcastAs(): string
    {
        return 'call.updated';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['call' => $this->call];
    }
}
