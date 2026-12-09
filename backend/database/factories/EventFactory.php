<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => fake()->sentence(4),
            'occurrence' => fake()->dateTimeBetween('-1 month', '+2 months'),
            'description' => fake()->optional()->paragraph(),
        ];
    }
}
