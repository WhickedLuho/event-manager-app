<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Agent-only endpoints (helpdesk queue and agent chat). */
class EnsureAgent
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isAgent()) {
            throw new ApiException(403, 'FORBIDDEN', 'This action is forbidden.');
        }

        return $next($request);
    }
}
