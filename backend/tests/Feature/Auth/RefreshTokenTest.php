<?php

namespace Tests\Feature\Auth;

use App\Models\RefreshToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RefreshTokenTest extends TestCase
{
    use LogsInUsers, RefreshDatabase;

    public function test_refresh_rotates_the_token(): void
    {
        [, $refreshToken] = $this->login($this->createUser());

        $response = $this->withRefreshCookie($refreshToken)->postJson('/api/auth/refresh')->assertOk();
        $newRefreshToken = $response->getCookie('refresh_token', false)->getValue();

        $this->assertNotSame($refreshToken, $newRefreshToken);
        $this->assertNotEmpty($response->json('access_token'));
        $this->assertDatabaseMissing('refresh_tokens', ['token_hash' => $refreshToken]);
        $this->assertSame(1, RefreshToken::whereNull('revoked_at')->count());
    }

    public function test_reusing_a_rotated_token_revokes_the_whole_family(): void
    {
        [, $refreshToken] = $this->login($this->createUser());

        $newRefreshToken = $this->withRefreshCookie($refreshToken)->postJson('/api/auth/refresh')
            ->getCookie('refresh_token', false)->getValue();
        $this->resetAuth();

        $this->withRefreshCookie($refreshToken)->postJson('/api/auth/refresh')->assertUnauthorized();
        $this->resetAuth();

        $this->withRefreshCookie($newRefreshToken)->postJson('/api/auth/refresh')->assertUnauthorized();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.token.reuse_detected']);
    }

    public function test_expired_refresh_token_is_rejected(): void
    {
        [, $refreshToken] = $this->login($this->createUser());

        $this->travel(8)->days();

        $this->withRefreshCookie($refreshToken)->postJson('/api/auth/refresh')->assertUnauthorized();
    }

    public function test_refresh_without_cookie_is_rejected(): void
    {
        $this->postJson('/api/auth/refresh')->assertUnauthorized();
    }
}
