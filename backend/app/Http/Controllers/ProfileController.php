<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Responses\SessionResponse;
use App\Services\Auth\AuthService;
use Illuminate\Http\JsonResponse;

class ProfileController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    /** Other sessions end; the current one continues with fresh tokens. */
    public function updatePassword(ChangePasswordRequest $request): JsonResponse
    {
        return SessionResponse::make($this->auth->changePassword($request->user(), $request->validated('password')));
    }
}
