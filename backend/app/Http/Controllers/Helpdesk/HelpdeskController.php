<?php

namespace App\Http\Controllers\Helpdesk;

use App\Http\Controllers\Controller;
use App\Http\Requests\Helpdesk\ListMessagesRequest;
use App\Http\Requests\Helpdesk\StoreMessageRequest;
use App\Http\Resources\ConversationResource;
use App\Http\Resources\MessageResource;
use App\Models\Conversation;
use App\Services\Helpdesk\HelpdeskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** The signed-in user's own helpdesk chat (users and agents alike). */
class HelpdeskController extends Controller
{
    public function __construct(private readonly HelpdeskService $helpdesk) {}

    public function current(Request $request): ConversationResource|JsonResponse
    {
        $conversation = $this->helpdesk->openConversation($request->user());

        return $conversation
            ? new ConversationResource($this->helpdesk->withMessages($conversation))
            : response()->json(['data' => null]);
    }

    public function storeMessage(StoreMessageRequest $request): MessageResource
    {
        return new MessageResource($this->helpdesk->sendUserMessage($request->user(), $request->validated('body')));
    }

    public function messages(ListMessagesRequest $request, Conversation $conversation): AnonymousResourceCollection
    {
        Gate::authorize('view', $conversation);

        return MessageResource::collection(
            $this->helpdesk->messagesAfter($conversation, $request->integer('after_id') ?: null),
        );
    }

    public function handover(Request $request, Conversation $conversation): ConversationResource
    {
        Gate::authorize('view', $conversation);

        return new ConversationResource($this->helpdesk->requestHandover($conversation, $request->user())->load('agent:id,name'));
    }

    public function close(Request $request, Conversation $conversation): ConversationResource
    {
        Gate::authorize('view', $conversation);

        return new ConversationResource($this->helpdesk->close($conversation, $request->user())->load('agent:id,name'));
    }
}
