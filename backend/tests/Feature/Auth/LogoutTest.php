<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use LogsInUsers, RefreshDatabase;

    public function test_logout_blacklists_the_access_token_and_revokes_the_refresh_token(): void
    {
        [$accessToken, $refreshToken] = $this->login($this->createUser());

        $this->withRefreshCookie($refreshToken)
            ->postJson('/api/auth/logout', [], $this->bearer($accessToken))
            ->assertOk()
            ->assertCookieExpired('refresh_token');
        $this->resetAuth();

        $this->getJson('/api/auth/me', $this->bearer($accessToken))->assertUnauthorized();
        $this->resetAuth();

        $this->withRefreshCookie($refreshToken)->postJson('/api/auth/refresh')->assertUnauthorized();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.logout']);
    }

    public function test_logout_is_allowed_while_a_password_change_is_required(): void
    {
        [$accessToken] = $this->login($this->createUser(['must_change_password' => true]));

        $this->postJson('/api/auth/logout', [], $this->bearer($accessToken))->assertOk();
    }
}
