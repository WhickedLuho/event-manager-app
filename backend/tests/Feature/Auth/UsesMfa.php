<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Auth\MfaService;
use App\Services\Auth\RefreshTokenService;
use Illuminate\Support\Facades\Auth;
use PragmaRX\Google2FA\Google2FA;

trait UsesMfa
{
    /** A TOTP code for the current 30-second step, or a neighbouring one ($offset). */
    protected function totp(User $user, int $offset = 0): string
    {
        $google2fa = app(Google2FA::class);

        return $google2fa->oathTotp($user->fresh()->mfa_secret, $google2fa->getTimestamp() + $offset);
    }

    /**
     * Tokens for a user without going through the MFA step of the login.
     *
     * @return array{0: string, 1: string} access token, refresh token
     */
    protected function loginWithoutMfa(User $user): array
    {
        $tokens = [Auth::guard('api')->login($user), app(RefreshTokenService::class)->issue($user)];
        $this->resetAuth();

        return $tokens;
    }

    /** @return list<string> recovery codes */
    protected function enableMfa(User $user): array
    {
        $mfa = app(MfaService::class);
        $mfa->setup($user);

        return $mfa->confirm($user, $this->totp($user, -1));
    }
}
