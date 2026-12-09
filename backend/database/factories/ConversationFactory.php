<?php

namespace Database\Factories;

use App\Enums\ConversationStatus;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Conversation>
 */
class ConversationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'status' => ConversationStatus::Bot,
        ];
    }

    public function waitingForAgent(): static
    {
        return $this->state(fn () => [
            'status' => ConversationStatus::WaitingForAgent,
            'handed_over_at' => now(),
        ]);
    }
}
