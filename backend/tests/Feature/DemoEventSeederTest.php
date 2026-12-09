<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Database\Seeders\DemoEventSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoEventSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_users_without_events_once(): void
    {
        $user = User::factory()->create();
        $agent = User::factory()->agent()->create();

        $this->seed(DemoEventSeeder::class);
        $count = $user->events()->count();
        $this->seed(DemoEventSeeder::class);

        $this->assertGreaterThanOrEqual(50, $count);
        $this->assertSame($count, $user->events()->count());
        $this->assertSame(0, Event::where('user_id', $agent->id)->count());
    }
}
