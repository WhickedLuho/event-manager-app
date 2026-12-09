<?php

namespace App\Http\Responses;

use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\RefreshTokenCookie;
use Illuminate\Http\JsonResponse;

/**
 * Successful login/refresh/password change: access token in the body,
 * refresh token only in the HttpOnly cookie (D-42).
 */
class SessionResponse
{
    /** @param  array{user: User, access_token: string, refresh_token: string}  $session */
    public static function make(array $session): JsonResponse
    {
        return response()->json([
            'access_token' => $session['access_token'],
            'token_type' => 'Bearer',
            'expires_in' => config('jwt.ttl') * 60,
            'user' => new UserResource($session['user']),
        ])->withCookie(RefreshTokenCookie::make($session['refresh_token']));
    }
}
