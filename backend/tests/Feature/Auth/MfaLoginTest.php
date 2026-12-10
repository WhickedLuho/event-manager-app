<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MfaLoginTest extends TestCase
{
    use LogsInUsers, RefreshDatabase, UsesMfa;

    public function test_login_asks_for_the_second_factor_without_starting_a_session(): void
    {
        $user = $this->createUser();
        $this->enableMfa($user);

        $response = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('mfa_required', true)
            ->assertJsonMissingPath('access_token');

        $this->assertNotEmpty($response->json('mfa_token'));
        $this->assertNull($response->getCookie('refresh_token', false));
        $this->assertDatabaseMissing('audit_logs', ['action' => 'auth.login.success', 'user_id' => $user->id]);
    }

    public function test_a_valid_totp_code_starts_the_session(): void
    {
        $user = $this->createUser();
        $this->enableMfa($user);

        $response = $this->verify($this->mfaToken($user), $this->totp($user))
            ->assertOk()
            ->assertJsonPath('user.mfa_enabled', true);
        $this->resetAuth();

        $this->assertNotNull($response->getCookie('refresh_token', false));
        $this->getJson('/api/auth/me', $this->bearer($response->json('access_token')))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login.success', 'user_id' => $user->id]);
    }

    public function test_the_mfa_token_is_not_an_access_token(): void
    {
        $user = $this->createUser();
        $this->enableMfa($user);

        $this->getJson('/api/auth/me', $this->bearer($this->mfaToken($user)))->assertUnauthorized();
    }

    public function test_an_access_token_is_not_an_mfa_token(): void
    {
        $user = $this->createUser();
        $this->enableMfa($user);
        [$accessToken] = $this->loginWithoutMfa($user);

        $this->verify($accessToken, $this->totp($user))->assertUnauthorized();
    }

    public function test_the_mfa_token_works_only_once(): void
    {
        $user = $this->createUser();
        $this->enableMfa($user);
        $mfaToken = $this->mfaToken($user);

        $this->verify($mfaToken, $this->totp($user))->assertOk();
        $this->resetAuth();

        $this->verify($mfaToken, $this->totp($user, 1))->assertUnauthorized();
    }

    public function test_a_wrong_code_is_rejected_and_the_token_can_be_used_again(): void
    {
        $user = $this->createUser();
        $this->enableMfa($user);
        $mfaToken = $this->mfaToken($user);

        $this->verify($mfaToken, '000000')->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.mfa.failed', 'user_id' => $user->id]);

        $this->verify($mfaToken, $this->totp($user))->assertOk();
    }

    public function test_the_mfa_token_expires_after_five_minutes(): void
    {
        $user = $this->createUser();
        $this->enableMfa($user);
        $mfaToken = $this->mfaToken($user);

        $this->travel(6)->minutes();

        $this->verify($mfaToken, '123456')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_a_recovery_code_works_once(): void
    {
        $user = $this->createUser();
        $codes = $this->enableMfa($user);

        $this->verify($this->mfaToken($user), $codes[0])->assertOk();
        $this->resetAuth();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.mfa.recovery_code_used', 'user_id' => $user->id]);

        $this->verify($this->mfaToken($user), $codes[0])->assertUnprocessable();
    }

    public function test_mfa_comes_before_the_initial_password_change(): void
    {
        $user = $this->createUser(['must_change_password' => true]);
        $this->enableMfa($user);

        $this->verify($this->mfaToken($user), $this->totp($user))
            ->assertOk()
            ->assertJsonPath('user.must_change_password', true);
    }

    public function test_verify_is_rate_limited_per_mfa_token(): void
    {
        $user = $this->createUser();
        $this->enableMfa($user);
        $mfaToken = $this->mfaToken($user);

        for ($i = 0; $i < 5; $i++) {
            $this->verify($mfaToken, '000000')->assertUnprocessable();
        }

        $this->verify($mfaToken, '000000')->assertTooManyRequests();
    }

    private function mfaToken(User $user): string
    {
        $token = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertOk()
            ->json('mfa_token');
        $this->resetAuth();

        return $token;
    }

    private function verify(string $mfaToken, string $code): TestResponse
    {
        return $this->postJson('/api/auth/mfa/verify', ['mfa_token' => $mfaToken, 'code' => $code]);
    }
}
