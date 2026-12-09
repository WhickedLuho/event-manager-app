<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class UserModelTest extends TestCase
{
    public function test_protected_fields_are_not_mass_assignable(): void
    {
        $user = new User([
            'name' => 'Mallory',
            'email' => 'mallory@example.test',
            'role' => 'agent',
            'must_change_password' => false,
            'mfa_secret' => 'stolen',
            'tokens_valid_after' => now(),
        ]);

        $this->assertSame('Mallory', $user->name);
        $this->assertNull($user->getAttributes()['role'] ?? null);
        $this->assertArrayNotHasKey('must_change_password', $user->getAttributes());
        $this->assertArrayNotHasKey('mfa_secret', $user->getAttributes());
        $this->assertArrayNotHasKey('tokens_valid_after', $user->getAttributes());
    }

    public function test_secrets_are_hidden_from_serialization(): void
    {
        $user = new User(['name' => 'Alice', 'email' => 'alice@example.test', 'password' => 'secret-password']);
        $user->mfa_secret = 'JBSWY3DPEHPK3PXP';

        $this->assertArrayNotHasKey('password', $user->toArray());
        $this->assertArrayNotHasKey('mfa_secret', $user->toArray());
    }
}
