<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Faker-generated sample events for the demo users, so the list, filters and paging have data.
 * Safe to re-run: a user who already has events is left untouched.
 * Faker is a dev dependency: this seeder is for local demos, not production.
 */
class DemoEventSeeder extends Seeder
{
    /** Enough for three pages with the default page size of 20. */
    private const COUNT = 80;

    public function run(): void
    {
        $users = User::where('role', Role::User)->whereDoesntHave('events')->get();

        foreach ($users as $user) {
            Event::factory()
                ->count(self::COUNT)
                ->for($user)
                // Past and upcoming events around today, so the past/upcoming filter shows both.
                ->state(fn () => ['occurrence' => fake()->dateTimeBetween('-3 months', '+3 months')])
                ->create();
        }
    }
}
