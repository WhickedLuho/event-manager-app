<?php

namespace App\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * The refresh token cookie: HttpOnly, Secure, SameSite=Strict, sent only to /api/auth (D-42).
 * SPA and API share one origin, so SameSite=Strict also protects against CSRF.
 */
class RefreshTokenCookie
{
    private const PATH = '/api/auth';

    public static function make(string $token): Cookie
    {
        return Cookie::create(
            name: self::name(),
            value: $token,
            expire: now()->addDays(config('auth.refresh_token.ttl_days')),
            path: self::PATH,
            secure: config('auth.refresh_token.secure'),
            httpOnly: true,
            raw: true,
            sameSite: Cookie::SAMESITE_STRICT,
        );
    }

    public static function forget(): Cookie
    {
        return Cookie::create(
            name: self::name(),
            value: '',
            expire: 1,
            path: self::PATH,
            secure: config('auth.refresh_token.secure'),
            httpOnly: true,
            raw: true,
            sameSite: Cookie::SAMESITE_STRICT,
        );
    }

    public static function from(Request $request): ?string
    {
        $value = $request->cookie(self::name());

        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function name(): string
    {
        return config('auth.refresh_token.cookie');
    }
}
