<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PasswordChangeTest extends TestCase
{
    use LogsInUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['auth.api', 'password.changed'])->get('/api/test/protected', fn () => ['ok' => true]);
    }

    public function test_pending_initial_password_blocks_business_routes_only(): void
    {
        [$accessToken] = $this->login($this->createUser(['must_change_password' => true]));

        $this->getJson('/api/test/protected', $this->bearer($accessToken))
            ->assertForbidden()
            ->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');
        $this->resetAuth();

        $this->getJson('/api/auth/me', $this->bearer($accessToken))->assertOk();
    }

    public function test_initial_password_change_clears_the_flag_and_keeps_the_user_logged_in(): void
    {
        $user = $this->createUser(['must_change_password' => true]);
        [$accessToken] = $this->login($user);

        $response = $this->postJson('/api/auth/password/initial', [
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ], $this->bearer($accessToken))->assertOk()->assertJsonPath('user.must_change_password', false);
        $this->resetAuth();

        $this->getJson('/api/test/protected', $this->bearer($response->json('access_token')))->assertOk();
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.password.changed', 'user_id' => $user->id]);
    }

    public function test_initial_password_change_is_rejected_when_not_required(): void
    {
        [$accessToken] = $this->login($this->createUser());

        $this->postJson('/api/auth/password/initial', [
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ], $this->bearer($accessToken))->assertForbidden();
    }

    public function test_weak_password_is_rejected(): void
    {
        [$accessToken] = $this->login($this->createUser(['must_change_password' => true]));

        $this->postJson('/api/auth/password/initial', [
            'password' => 'short',
            'password_confirmation' => 'short',
        ], $this->bearer($accessToken))->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_password_change_invalidates_older_access_and_refresh_tokens(): void
    {
        $user = $this->createUser();
        [$oldAccessToken, $oldRefreshToken] = $this->login($user);

        $this->travel(2)->seconds();

        $response = $this->putJson('/api/profile/password', [
            'current_password' => self::PASSWORD,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ], $this->bearer($oldAccessToken))->assertOk();
        $this->resetAuth();

        $this->getJson('/api/auth/me', $this->bearer($oldAccessToken))->assertUnauthorized();
        $this->resetAuth();

        $this->getJson('/api/auth/me', $this->bearer($response->json('access_token')))->assertOk();
        $this->resetAuth();

        $this->withRefreshCookie($oldRefreshToken)->postJson('/api/auth/refresh')->assertUnauthorized();
    }

    public function test_password_change_requires_the_current_password(): void
    {
        [$accessToken] = $this->login($this->createUser());

        $this->putJson('/api/profile/password', [
            'current_password' => 'Wrong-Pass123',
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ], $this->bearer($accessToken))->assertUnprocessable()->assertJsonValidationErrors('current_password');
    }
}
