<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\Helpdesk\AgentConversationController;
use App\Http\Controllers\Helpdesk\CallController;
use App\Http\Controllers\Helpdesk\HelpdeskController;
use App\Http\Controllers\MfaController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class);

// Public auth endpoints, each with its own rate limit.
Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('mfa/verify', [AuthController::class, 'verifyMfa'])->middleware('throttle:mfa-verify');
    Route::post('refresh', [AuthController::class, 'refresh'])->middleware('throttle:refresh');
    Route::post('password/forgot', [PasswordResetController::class, 'forgot'])->middleware('throttle:password-forgot');
    Route::post('password/reset', [PasswordResetController::class, 'reset'])->middleware('throttle:password-reset');
});

Route::middleware(['auth.api', 'throttle:api'])->group(function () {
    // Allowed even while the initial password change is pending.
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/password/initial', [AuthController::class, 'initialPassword']);

    // Business endpoints: blocked until the initial password is changed.
    Route::middleware('password.changed')->group(function () {
        Route::put('profile/password', [ProfileController::class, 'updatePassword']);
        Route::prefix('profile/mfa')->controller(MfaController::class)->group(function () {
            Route::post('setup', 'setup');
            Route::post('confirm', 'confirm');
            Route::post('disable', 'disable');
            Route::post('recovery-codes', 'regenerateRecoveryCodes');
        });

        Route::apiResource('events', EventController::class)->except('update');
        Route::patch('events/{event}', [EventController::class, 'update'])->name('events.update');

        // Helpdesk, own chat: every signed-in user, agents included.
        Route::prefix('helpdesk')->controller(HelpdeskController::class)->group(function () {
            Route::get('conversation', 'current');
            Route::post('messages', 'storeMessage')->middleware('throttle:helpdesk');
            Route::get('conversations/{conversation}/messages', 'messages');
            Route::post('conversations/{conversation}/handover', 'handover');
            Route::post('conversations/{conversation}/close', 'close');
        });

        // Voice call: the assigned agent calls the customer; audio is peer to peer, the API only relays the setup.
        Route::prefix('helpdesk/conversations/{conversation}/call')->controller(CallController::class)->group(function () {
            Route::middleware('throttle:call')->group(function () {
                Route::get('/', 'show');
                Route::post('/', 'start');
                Route::post('accept', 'accept');
                Route::post('decline', 'decline');
                Route::post('end', 'end');
            });
            Route::post('signal', 'signal')->middleware('throttle:call-signal');
        });

        // Helpdesk, agent side: queue, history and the claimed chats.
        Route::prefix('agent/conversations')->middleware('agent')->controller(AgentConversationController::class)->group(function () {
            Route::get('/', 'index');
            Route::get('{conversation}', 'show');
            Route::post('{conversation}/claim', 'claim');
            Route::post('{conversation}/messages', 'storeMessage')->middleware('throttle:helpdesk');
            Route::post('{conversation}/close', 'close');
        });
    });
});
