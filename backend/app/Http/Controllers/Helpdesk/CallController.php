<?php

namespace App\Http\Controllers\Helpdesk;

use App\Http\Controllers\Controller;
use App\Http\Requests\Helpdesk\CallSignalRequest;
use App\Http\Requests\Helpdesk\EndCallRequest;
use App\Models\Conversation;
use App\Services\Helpdesk\CallService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Voice call of a conversation: the assigned agent calls, the customer answers. */
class CallController extends Controller
{
    public function __construct(private readonly CallService $calls) {}

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('joinCall', $conversation);

        return response()->json(['data' => $this->calls->current($conversation)]);
    }

    public function start(Request $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('startCall', $conversation);

        return response()->json(['data' => $this->calls->start($conversation, $request->user())], 201);
    }

    public function accept(Request $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('answerCall', $conversation);

        return response()->json(['data' => $this->calls->accept($conversation, $request->user())]);
    }

    public function decline(Request $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('answerCall', $conversation);

        return response()->json(['data' => $this->calls->decline($conversation, $request->user())]);
    }

    public function end(EndCallRequest $request, Conversation $conversation): Response
    {
        Gate::authorize('joinCall', $conversation);

        $this->calls->end($conversation, $request->user(), $request->validated('reason') ?? 'hangup');

        return response()->noContent();
    }

    public function signal(CallSignalRequest $request, Conversation $conversation): Response
    {
        Gate::authorize('joinCall', $conversation);

        $this->calls->signal($conversation, $request->user(), $request->validated('type'), $request->validated('payload'));

        return response()->noContent();
    }
}
