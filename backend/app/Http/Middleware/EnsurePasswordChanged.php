<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks business endpoints until a seeded user replaces the initial password (S-05).
 * Enforced on the backend, so it cannot be bypassed with direct API calls.
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password) {
            throw new ApiException(403, 'PASSWORD_CHANGE_REQUIRED', 'Password change required.');
        }

        return $next($request);
    }
}
