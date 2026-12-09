<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Testing\TestResponse;

trait LogsInUsers
{
    protected const PASSWORD = 'Initial-Pass123';

    protected const NEW_PASSWORD = 'Brand-New-Pass456';

    protected function createUser(array $attributes = []): User
    {
        return User::factory()->create(['password' => self::PASSWORD, ...$attributes]);
    }

    /** @return array{0: string, 1: string, 2: TestResponse} access token, refresh token, response */
    protected function login(User $user, string $password = self::PASSWORD): array
    {
        $response = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => $password])->assertOk();
        $this->resetAuth();

        return [$response->json('access_token'), $response->getCookie('refresh_token', false)->getValue(), $response];
    }

    /**
     * Send the refresh cookie. JSON test requests drop cookies unless credentials are enabled,
     * which would make every refresh test pass or fail for the wrong reason.
     */
    protected function withRefreshCookie(string $refreshToken): static
    {
        return $this->withCredentials()->withUnencryptedCookie('refresh_token', $refreshToken);
    }

    /** @return array<string, string> */
    protected function bearer(string $accessToken): array
    {
        return ['Authorization' => 'Bearer '.$accessToken];
    }
}
