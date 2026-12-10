<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MfaProfileTest extends TestCase
{
    use LogsInUsers, RefreshDatabase, UsesMfa;

    public function test_setup_and_confirm_enable_mfa_and_return_recovery_codes_once(): void
    {
        $user = $this->createUser();
        [$accessToken] = $this->login($user);

        $this->postJson('/api/profile/mfa/setup', [], $this->bearer($accessToken))
            ->assertOk()
            ->assertJsonStructure(['secret', 'qr_code']);
        $this->assertFalse($user->fresh()->hasMfaEnabled());

        $response = $this->postJson('/api/profile/mfa/confirm', ['code' => $this->totp($user)], $this->bearer($accessToken))
            ->assertOk()
            ->assertJsonCount(8, 'recovery_codes');

        $this->assertMatchesRegularExpression('/^[A-Z0-9]{5}-[A-Z0-9]{5}$/', $response->json('recovery_codes.0'));
        $this->assertTrue($user->fresh()->hasMfaEnabled());
        $this->assertDatabaseCount('mfa_recovery_codes', 8);
        $this->assertDatabaseMissing('mfa_recovery_codes', ['code_hash' => $response->json('recovery_codes.0')]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.mfa.enabled', 'user_id' => $user->id]);
        $this->getJson('/api/auth/me', $this->bearer($accessToken))->assertJsonPath('data.mfa_enabled', true);
    }

    public function test_secret_is_stored_encrypted(): void
    {
        $user = $this->createUser();
        [$accessToken] = $this->login($user);

        $secret = $this->postJson('/api/profile/mfa/setup', [], $this->bearer($accessToken))->json('secret');

        $this->assertDatabaseMissing('users', ['id' => $user->id, 'mfa_secret' => $secret]);
        $this->assertSame($secret, $user->fresh()->mfa_secret);
    }

    public function test_confirm_rejects_a_wrong_code(): void
    {
        $user = $this->createUser();
        [$accessToken] = $this->login($user);
        $this->postJson('/api/profile/mfa/setup', [], $this->bearer($accessToken));

        $this->postJson('/api/profile/mfa/confirm', ['code' => '000000'], $this->bearer($accessToken))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');
        $this->assertFalse($user->fresh()->hasMfaEnabled());
    }

    public function test_confirm_without_setup_is_a_conflict(): void
    {
        [$accessToken] = $this->login($this->createUser());

        $this->postJson('/api/profile/mfa/confirm', ['code' => '123456'], $this->bearer($accessToken))
            ->assertStatus(409)
            ->assertJsonPath('code', 'MFA_SETUP_REQUIRED');
    }

    public function test_setup_is_a_conflict_when_mfa_is_already_enabled(): void
    {
        $user = $this->createUser();
        $this->enableMfa($user);
        [$accessToken] = $this->loginWithoutMfa($user);

        $this->postJson('/api/profile/mfa/setup', [], $this->bearer($accessToken))
            ->assertStatus(409)
            ->assertJsonPath('code', 'MFA_ALREADY_ENABLED');
    }

    public function test_disable_needs_password_and_code_and_ends_other_sessions(): void
    {
        $user = $this->createUser();
        $this->enableMfa($user);
        [$oldAccessToken, $oldRefreshToken] = $this->loginWithoutMfa($user);
        $this->travel(2)->seconds();

        $this->postJson('/api/profile/mfa/disable', [
            'current_password' => 'Wrong-Pass123',
            'code' => $this->totp($user),
        ], $this->bearer($oldAccessToken))->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->resetAuth();

        $response = $this->postJson('/api/profile/mfa/disable', [
            'current_password' => self::PASSWORD,
            'code' => $this->totp($user),
        ], $this->bearer($oldAccessToken))->assertOk()->assertJsonPath('user.mfa_enabled', false);
        $this->resetAuth();

        $user->refresh();
        $this->assertNull($user->mfa_secret);
        $this->assertDatabaseCount('mfa_recovery_codes', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.mfa.disabled', 'user_id' => $user->id]);

        $this->getJson('/api/auth/me', $this->bearer($oldAccessToken))->assertUnauthorized();
        $this->resetAuth();
        $this->getJson('/api/auth/me', $this->bearer($response->json('access_token')))->assertOk();
        $this->resetAuth();
        $this->withRefreshCookie($oldRefreshToken)->postJson('/api/auth/refresh')->assertUnauthorized();
    }

    public function test_disable_accepts_a_recovery_code(): void
    {
        $user = $this->createUser();
        $codes = $this->enableMfa($user);
        [$accessToken] = $this->loginWithoutMfa($user);

        $this->postJson('/api/profile/mfa/disable', [
            'current_password' => self::PASSWORD,
            'code' => strtolower($codes[0]),
        ], $this->bearer($accessToken))->assertOk();

        $this->assertFalse($user->fresh()->hasMfaEnabled());
    }

    public function test_a_totp_code_cannot_be_replayed(): void
    {
        $user = $this->createUser();
        $this->enableMfa($user);
        [$accessToken] = $this->loginWithoutMfa($user);
        $code = $this->totp($user);

        $payload = ['current_password' => self::PASSWORD, 'code' => $code];
        $this->postJson('/api/profile/mfa/recovery-codes', $payload, $this->bearer($accessToken))->assertOk();
        $this->postJson('/api/profile/mfa/recovery-codes', $payload, $this->bearer($accessToken))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.mfa.failed', 'user_id' => $user->id]);
    }

    public function test_regenerating_recovery_codes_invalidates_the_old_ones(): void
    {
        $user = $this->createUser();
        $oldCodes = $this->enableMfa($user);
        [$accessToken] = $this->loginWithoutMfa($user);

        $newCodes = $this->postJson('/api/profile/mfa/recovery-codes', [
            'current_password' => self::PASSWORD,
            'code' => $this->totp($user),
        ], $this->bearer($accessToken))->assertOk()->json('recovery_codes');

        $this->assertCount(8, $newCodes);
        $this->assertDatabaseCount('mfa_recovery_codes', 8);

        $this->postJson('/api/profile/mfa/disable', [
            'current_password' => self::PASSWORD,
            'code' => $oldCodes[1],
        ], $this->bearer($accessToken))->assertUnprocessable();
    }

    public function test_disable_is_a_conflict_when_mfa_is_off(): void
    {
        [$accessToken] = $this->login($this->createUser());

        $this->postJson('/api/profile/mfa/disable', [
            'current_password' => self::PASSWORD,
            'code' => '123456',
        ], $this->bearer($accessToken))->assertStatus(409)->assertJsonPath('code', 'MFA_NOT_ENABLED');
    }

    public function test_guests_cannot_reach_the_mfa_endpoints(): void
    {
        $this->postJson('/api/profile/mfa/setup')->assertUnauthorized();
    }
}
