<?php

namespace App\Services\Auth;

use App\Enums\AuditCategory;
use App\Exceptions\ApiException;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Login, logout and password changes.
 */
class AuthService
{
    private const MFA_TOKEN_TTL_MINUTES = 5;

    public function __construct(
        private readonly RefreshTokenService $refreshTokens,
        private readonly MfaService $mfa,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Check the credentials and start a session, or, with MFA on, ask for the second factor.
     *
     * @return array{user: User, access_token: string, refresh_token: string}|array{mfa_token: string}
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

        if ($user->hasMfaEnabled()) {
            return ['mfa_token' => $this->issueMfaToken($user)];
        }

        $this->audit->log(AuditCategory::Security, 'auth.login.success', $user);

        return $this->startSession($user);
    }

    /**
     * Second login step: TOTP or recovery code. The MFA token works only once.
     *
     * @return array{user: User, access_token: string, refresh_token: string}
     *
     * @throws ApiException 401 for a missing, expired or already used MFA token.
     * @throws ValidationException For a wrong code; the token stays valid until it expires.
     */
    public function verifyMfa(string $mfaToken, string $code): array
    {
        $user = $this->userFromMfaToken($mfaToken);

        if (! $this->mfa->verify($user, $code)) {
            throw ValidationException::withMessages(['code' => 'The code is invalid.']);
        }

        // pull() reads and deletes in one step: of two parallel requests only one gets the session.
        if (Cache::pull($this->mfaTokenKey($mfaToken)) === null) {
            throw $this->mfaTokenExpired();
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
     */
    public function setPassword(User $user, string $password): void
    {
        $user->password = $password;
        $user->must_change_password = false;
        $user->save();

        $this->endAllSessions($user);
    }

    /**
     * End every session of the user and start a new one for the current client.
     *
     * @return array{user: User, access_token: string, refresh_token: string}
     */
    public function restartSession(User $user): array
    {
        $this->endAllSessions($user);

        return $this->startSession($user);
    }

    /** Access tokens issued before tokens_valid_after are rejected by the auth middleware. */
    private function endAllSessions(User $user): void
    {
        $user->tokens_valid_after = now();
        $user->save();

        $this->refreshTokens->revokeAllFor($user);
    }

    /**
     * An opaque random token, good only for the MFA step. Redis keeps just its hash and the
     * user id, so it can never pass as an access token and it is gone after use or expiry.
     */
    private function issueMfaToken(User $user): string
    {
        $token = Str::random(64);
        Cache::put($this->mfaTokenKey($token), $user->id, now()->addMinutes(self::MFA_TOKEN_TTL_MINUTES));

        return $token;
    }

    private function userFromMfaToken(string $mfaToken): User
    {
        $user = User::find(Cache::get($this->mfaTokenKey($mfaToken)));

        return $user ?? throw $this->mfaTokenExpired();
    }

    private function mfaTokenKey(string $mfaToken): string
    {
        return 'mfa-login:'.hash('sha256', $mfaToken);
    }

    private function mfaTokenExpired(): ApiException
    {
        return new ApiException(401, 'UNAUTHENTICATED', 'The sign-in has expired. Please sign in again.');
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
