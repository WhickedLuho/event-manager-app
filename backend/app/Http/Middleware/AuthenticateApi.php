<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * JWT authentication for API routes (D-42):
 * - valid, non-blacklisted access token,
 * - issued after the user's last password change (tokens_valid_after),
 * - fail closed (503) if the blacklist (Redis) cannot be checked.
 */
class AuthenticateApi
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('api');

        // A Redis failure during the blacklist check surfaces as 503 via ApiExceptionRenderer (fail closed).
        /** @var User|null $user */
        $user = $guard->user();
        $issuedAt = $user ? (int) $guard->payload()->get('iat') : 0;

        if ($user === null || $this->issuedBeforeInvalidation($user, $issuedAt)) {
            throw new AuthenticationException;
        }

        return $next($request);
    }

    private function issuedBeforeInvalidation(User $user, int $issuedAt): bool
    {
        return $user->tokens_valid_after !== null && $issuedAt < $user->tokens_valid_after->getTimestamp();
    }
}
