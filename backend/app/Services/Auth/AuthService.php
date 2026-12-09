<?php

namespace App\Services\Auth;

use App\Enums\AuditCategory;
use App\Exceptions\ApiException;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Login, logout and password changes (D-42, section 2.7 of block 02).
 */
class AuthService
{
    public function __construct(
        private readonly RefreshTokenService $refreshTokens,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Check the credentials and start a session.
     * Step 7 (MFA) adds an mfa_token challenge here for users with MFA enabled.
     *
     * @return array{user: User, access_token: string, refresh_token: string}
     *
     * @throws ApiException Same 401 for unknown e-mail and wrong password (no user enumeration).
     */
    public function login(string $email, string $password): array
    {
        $user = User::where('email', $email)->first();

        if ($user === null) {
            // Spend about the same time as a real check, so timing does not reveal unknown e-mails.
            Hash::make($password);
        }

        if ($user === null || ! Hash::check($password, $user->password)) {
            // No e-mail in the log: for unknown accounts it may even be a mistyped password.
            $this->audit->log(AuditCategory::Security, 'auth.login.failed', $user);

            throw new ApiException(401, 'UNAUTHENTICATED', 'Invalid e-mail or password.');
        }

        $this->audit->log(AuditCategory::Security, 'auth.login.success', $user);

        return $this->startSession($user);
    }

    /** Revoke the refresh token family and blacklist the current access token. */
    public function logout(User $user, ?string $refreshToken): void
    {
        if ($refreshToken !== null) {
            $this->refreshTokens->revokeFamilyOf($user, $refreshToken);
        }

        Auth::guard('api')->logout();

        $this->audit->log(AuditCategory::Security, 'auth.logout', $user);
    }

    /**
     * Exchange a refresh token for a new access + refresh token pair.
     *
     * @return array{user: User, access_token: string, refresh_token: string}
     */
    public function refresh(string $refreshToken): array
    {
        [$user, $newRefreshToken] = $this->refreshTokens->rotate($refreshToken);

        return [
            'user' => $user,
            'access_token' => Auth::guard('api')->login($user),
            'refresh_token' => $newRefreshToken,
        ];
    }

    /**
     * Set a new password, end every other session and keep the current user logged in.
     *
     * @return array{user: User, access_token: string, refresh_token: string}
     */
    public function changePassword(User $user, string $password): array
    {
        $this->setPassword($user, $password);
        $this->audit->log(AuditCategory::Security, 'auth.password.changed', $user);

        return $this->startSession($user);
    }

    /**
     * New password + session invalidation; shared by password change and reset.
     * Access tokens issued before tokens_valid_after are rejected by the auth middleware.
     */
    public function setPassword(User $user, string $password): void
    {
        $user->password = $password;
        $user->must_change_password = false;
        $user->tokens_valid_after = now();
        $user->save();

        $this->refreshTokens->revokeAllFor($user);
    }

    /** @return array{user: User, access_token: string, refresh_token: string} */
    private function startSession(User $user): array
    {
        return [
            'user' => $user,
            'access_token' => Auth::guard('api')->login($user),
            'refresh_token' => $this->refreshTokens->issue($user),
        ];
    }
}
