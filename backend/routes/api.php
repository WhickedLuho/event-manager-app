<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class);

// Public auth endpoints, each with its own rate limit (D-42).
Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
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

        Route::apiResource('events', EventController::class)->except('update');
        Route::patch('events/{event}', [EventController::class, 'update'])->name('events.update');
    });
});
