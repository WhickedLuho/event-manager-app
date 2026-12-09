<?php

namespace App\Services\Auth;

use App\Enums\AuditCategory;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * E-mail based password reset with Laravel's Password Broker (60 min, single use).
 */
class PasswordResetService
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly AuditLogger $audit,
    ) {}

    /** Always succeeds from the caller's view, so the response never reveals whether the e-mail exists. */
    public function sendResetLink(string $email): void
    {
        $user = User::where('email', $email)->first();

        $this->audit->log(AuditCategory::Security, 'auth.password.reset_requested', $user);

        // Always ask the broker: it handles unknown users itself and evens out the response time.
        Password::broker()->sendResetLink(['email' => $email]);
    }

    /**
     * @param  array{email: string, token: string, password: string, password_confirmation: string}  $data
     *
     * @throws ValidationException Invalid or expired token.
     */
    public function reset(array $data): void
    {
        $status = Password::broker()->reset($data, function (User $user, string $password) {
            $this->auth->setPassword($user, $password);
            $this->audit->log(AuditCategory::Security, 'auth.password.reset', $user);
        });

        if ($status !== Password::PASSWORD_RESET) {
            // One message for unknown e-mail and bad token, so the response reveals nothing.
            throw ValidationException::withMessages(['email' => [__(Password::INVALID_TOKEN)]]);
        }
    }
}
