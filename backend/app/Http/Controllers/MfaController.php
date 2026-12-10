<?php

namespace App\Http\Controllers;

use App\Http\Requests\Profile\ConfirmMfaRequest;
use App\Http\Requests\Profile\MfaChallengeRequest;
use App\Http\Responses\SessionResponse;
use App\Services\Auth\AuthService;
use App\Services\Auth\MfaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MfaController extends Controller
{
    public function __construct(
        private readonly MfaService $mfa,
        private readonly AuthService $auth,
    ) {}

    public function setup(Request $request): JsonResponse
    {
        return response()->json($this->mfa->setup($request->user()));
    }

    public function confirm(ConfirmMfaRequest $request): JsonResponse
    {
        $codes = $this->mfa->confirm($request->user(), $request->validated('code'));

        return response()->json(['recovery_codes' => $codes]);
    }

    /** Every session ends; the current one continues with fresh tokens. */
    public function disable(MfaChallengeRequest $request): JsonResponse
    {
        $this->mfa->disable($request->user(), $request->validated('code'));

        return SessionResponse::make($this->auth->restartSession($request->user()));
    }

    public function regenerateRecoveryCodes(MfaChallengeRequest $request): JsonResponse
    {
        $codes = $this->mfa->regenerateRecoveryCodes($request->user(), $request->validated('code'));

        return response()->json(['recovery_codes' => $codes]);
    }
}
