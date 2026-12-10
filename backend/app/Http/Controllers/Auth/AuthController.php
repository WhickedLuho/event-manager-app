<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\InitialPasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\VerifyMfaRequest;
use App\Http\Resources\UserResource;
use App\Http\Responses\SessionResponse;
use App\Models\User;
use App\Services\Auth\AuthService;
use App\Support\RefreshTokenCookie;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->auth->login($request->validated('email'), $request->validated('password'));

        if (isset($result['mfa_token'])) {
            return response()->json(['mfa_required' => true, 'mfa_token' => $result['mfa_token']]);
        }

        return SessionResponse::make($result);
    }

    public function verifyMfa(VerifyMfaRequest $request): JsonResponse
    {
        return SessionResponse::make($this->auth->verifyMfa($request->validated('mfa_token'), $request->validated('code')));
    }

    public function refresh(Request $request): JsonResponse
    {
        try {
            $refreshToken = RefreshTokenCookie::from($request) ?? throw new AuthenticationException;

            return SessionResponse::make($this->auth->refresh($refreshToken));
        } catch (AuthenticationException) {
            // A dead refresh token: also drop the cookie, so the browser stops sending it.
            return response()->json(['message' => 'Unauthenticated.', 'code' => 'UNAUTHENTICATED'], 401)
                ->withCookie(RefreshTokenCookie::forget());
        }
    }

    public function logout(Request $request): JsonResponse
    {
        $this->auth->logout($request->user(), RefreshTokenCookie::from($request));

        return response()->json(['message' => 'Logged out.'])->withCookie(RefreshTokenCookie::forget());
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function initialPassword(InitialPasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->must_change_password) {
            throw new ApiException(403, 'FORBIDDEN', 'Password change is not required.');
        }

        return SessionResponse::make($this->auth->changePassword($user, $request->validated('password')));
    }
}
