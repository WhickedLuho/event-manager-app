<?php

namespace Tests\Feature\Auth;

use App\Models\RefreshToken;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use LogsInUsers, RefreshDatabase;

    public function test_forgot_sends_a_link_to_a_known_address(): void
    {
        Notification::fake();
        $user = $this->createUser();

        $this->postJson('/api/auth/password/forgot', ['email' => $user->email])->assertOk();

        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($user) {
            $url = $notification->toMail($user)->actionUrl;

            return str_starts_with($url, config('app.url').'/reset-password?token=');
        });
    }

    public function test_forgot_gives_the_same_answer_for_an_unknown_address(): void
    {
        Notification::fake();
        $known = $this->postJson('/api/auth/password/forgot', ['email' => $this->createUser()->email])->assertOk();

        $unknown = $this->postJson('/api/auth/password/forgot', ['email' => 'nobody@example.test'])->assertOk();

        $this->assertSame($known->json(), $unknown->json());
    }

    public function test_reset_with_a_valid_token_sets_the_password_and_ends_sessions(): void
    {
        $user = $this->createUser(['must_change_password' => true]);
        $this->login($user);
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/auth/password/reset', [
            'email' => $user->email,
            'token' => $token,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ])->assertOk();

        $user->refresh();
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->password));
        $this->assertFalse($user->must_change_password);
        $this->assertSame(0, RefreshToken::whereNull('revoked_at')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.password.reset', 'user_id' => $user->id]);
    }

    public function test_reset_with_an_invalid_token_fails(): void
    {
        $user = $this->createUser();

        $this->postJson('/api/auth/password/reset', [
            'email' => $user->email,
            'token' => 'invalid-token',
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_reset_gives_the_same_error_for_an_unknown_address_and_a_bad_token(): void
    {
        $payload = ['token' => 'invalid-token', 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD];

        $badToken = $this->postJson('/api/auth/password/reset', ['email' => $this->createUser()->email, ...$payload])->assertUnprocessable();
        $unknown = $this->postJson('/api/auth/password/reset', ['email' => 'nobody@example.test', ...$payload])->assertUnprocessable();

        $this->assertSame($badToken->json('errors.email'), $unknown->json('errors.email'));
    }

    public function test_forgot_is_rate_limited_per_address(): void
    {
        Notification::fake();
        $email = $this->createUser()->email;

        foreach (range(1, 3) as $attempt) {
            $this->postJson('/api/auth/password/forgot', ['email' => $email])->assertOk();
        }

        $this->postJson('/api/auth/password/forgot', ['email' => $email])
            ->assertStatus(429)
            ->assertJsonPath('code', 'RATE_LIMITED');
    }
}
