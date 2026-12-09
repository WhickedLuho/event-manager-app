<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_the_predefined_users(): void
    {
        $this->seed(UserSeeder::class);

        $this->assertSame(3, User::count());
        $this->assertSame(Role::Agent, User::where('email', 'agent@example.test')->first()->role);
        $this->assertSame(2, User::where('role', Role::User)->count());

        User::all()->each(function (User $user) {
            $this->assertTrue($user->must_change_password);
            $this->assertSame('argon2id', password_get_info($user->password)['algoName']);
        });
    }

    public function test_initial_passwords_are_printed_only_once(): void
    {
        $this->artisan('db:seed', ['--class' => UserSeeder::class])
            ->expectsOutputToContain('Initial passwords are shown only now')
            ->assertSuccessful();

        $this->artisan('db:seed', ['--class' => UserSeeder::class])
            ->doesntExpectOutputToContain('Initial passwords are shown only now')
            ->assertSuccessful();
    }

    public function test_rerun_does_not_touch_existing_users(): void
    {
        $this->seed(UserSeeder::class);
        $hashes = User::pluck('password', 'email');

        $this->seed(UserSeeder::class);

        $this->assertSame(3, User::count());
        $this->assertEquals($hashes, User::pluck('password', 'email'));
    }
}
