<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Creates the predefined accounts (there is no public registration, D-17).
 * Safe to re-run: existing users are never modified (S-03).
 */
class UserSeeder extends Seeder
{
    /** @var list<array{name: string, email: string, role: Role}> */
    private const USERS = [
        ['name' => 'Demo User', 'email' => 'user@example.test', 'role' => Role::User],
        ['name' => 'Second User', 'email' => 'user2@example.test', 'role' => Role::User],
        ['name' => 'Helpdesk Agent', 'email' => 'agent@example.test', 'role' => Role::Agent],
    ];

    public function run(): void
    {
        $created = [];

        foreach (self::USERS as $data) {
            if (User::where('email', $data['email'])->exists()) {
                continue;
            }

            $password = Str::password(16);

            $user = new User(['name' => $data['name'], 'email' => $data['email'], 'password' => $password]);
            $user->role = $data['role'];
            $user->must_change_password = true;
            $user->save();

            $created[] = [$data['name'], $data['email'], $data['role']->value, $password];
        }

        // Seeders run via artisan, so $this->command is set; without it there is no one to show passwords to.
        if ($created === [] || $this->command === null) {
            return;
        }

        $this->command->table(['Name', 'E-mail', 'Role', 'Initial password'], $created);
        $this->command->warn('Initial passwords are shown only now. Users must change them at first login.');
    }
}
