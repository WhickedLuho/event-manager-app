<?php

namespace App\Providers;

use App\Contracts\HelpdeskAssistant;
use App\Models\User;
use App\Services\Helpdesk\AiHelpdeskAssistant;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use PHPOpenSourceSaver\JWTAuth\Http\Parser\AuthHeaders;
use PHPOpenSourceSaver\JWTAuth\Http\Parser\Parser;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Access tokens only from the Authorization header, never from query string or body (they would end up in logs).
        $this->app->extend('tymon.jwt.parser', fn (Parser $parser) => $parser->setChain([new AuthHeaders]));

        // Tests bind a fake; the real provider is chosen in config/ai.php.
        $this->app->bind(HelpdeskAssistant::class, AiHelpdeskAssistant::class);
    }

    public function boot(): void
    {
        // Password rule for every password set by a user.
        Password::defaults(fn () => Password::min(12)->mixedCase()->numbers());

        // The reset link points to the SPA, which posts the token back to the API.
        ResetPassword::createUrlUsing(fn (User $user, string $token) => config('app.url').'/reset-password?'
            .http_build_query(['token' => $token, 'email' => $user->email]));

        $this->configureRateLimiting();
    }

    /** Rate limits. */
    private function configureRateLimiting(): void
    {
        $email = fn (Request $request) => strtolower((string) $request->input('email'));

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by($email($request).'|'.$request->ip()));

        // Per MFA token, so the 6-digit code cannot be guessed; per IP against fresh tokens.
        RateLimiter::for('mfa-verify', fn (Request $request) => [
            Limit::perMinute(5)->by('token:'.hash('sha256', (string) $request->input('mfa_token'))),
            Limit::perMinute(20)->by('ip:'.$request->ip()),
        ]);

        RateLimiter::for('password-forgot', fn (Request $request) => [
            Limit::perHour(3)->by('email:'.$email($request)),
            Limit::perHour(10)->by('ip:'.$request->ip()),
        ]);

        RateLimiter::for('password-reset', fn (Request $request) => Limit::perHour(10)->by($request->ip()));

        RateLimiter::for('refresh', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));

        // Chat messages per user; also caps the AI calls a single user can trigger.
        RateLimiter::for('helpdesk', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id ?: $request->ip()));

        // Voice call control, and its WebRTC setup messages (one call sends many ICE candidates).
        RateLimiter::for('call', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('call-signal', fn (Request $request) => Limit::perMinute(300)->by($request->user()?->id ?: $request->ip()));
    }
}
