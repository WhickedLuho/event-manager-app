<?php

namespace Tests\Feature\Auth;

use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use LogsInUsers, RefreshDatabase;

    public function test_login_returns_access_token_and_secure_refresh_cookie(): void
    {
        $user = $this->createUser();

        [, , $response] = $this->login($user);

        $response->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('expires_in', 900)
            ->assertJsonPath('user.email', $user->email)
            ->assertJsonPath('user.role', 'user')
            ->assertJsonPath('user.mfa_enabled', false)
            ->assertJsonMissingPath('refresh_token');

        $cookie = $response->getCookie('refresh_token', false);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertTrue($cookie->isSecure());
        $this->assertSame('strict', $cookie->getSameSite());
        $this->assertSame('/api/auth', $cookie->getPath());
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login.success', 'user_id' => $user->id]);
    }

    public function test_wrong_password_and_unknown_email_get_the_same_response(): void
    {
        $user = $this->createUser();

        $wrongPassword = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'Wrong-Pass123'])
            ->assertUnauthorized();
        $unknownEmail = $this->postJson('/api/auth/login', ['email' => 'nobody@example.test', 'password' => 'Wrong-Pass123'])
            ->assertUnauthorized();

        $this->assertSame($wrongPassword->json(), $unknownEmail->json());
        $this->assertSame('UNAUTHENTICATED', $wrongPassword->json('code'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login.failed', 'user_id' => $user->id]);
        $failed = AuditLog::where('action', 'auth.login.failed')->get();
        $this->assertNotEmpty($failed);
        $failed->each(fn (AuditLog $log) => $this->assertStringNotContainsString('Wrong-Pass123', (string) json_encode($log->metadata)));
    }

    public function test_me_returns_the_current_user(): void
    {
        $user = $this->createUser();
        [$accessToken] = $this->login($user);

        $this->getJson('/api/auth/me', $this->bearer($accessToken))
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonMissingPath('data.password');
    }

    public function test_me_requires_a_token(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_login_is_rate_limited(): void
    {
        $user = $this->createUser();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'Wrong-Pass123'])->assertUnauthorized();
        }

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'Wrong-Pass123'])
            ->assertStatus(429)
            ->assertJsonPath('code', 'RATE_LIMITED');
    }
}
