<?php

namespace App\Http\Controllers\Helpdesk;

use App\Http\Controllers\Controller;
use App\Http\Requests\Helpdesk\ListConversationsRequest;
use App\Http\Requests\Helpdesk\StoreMessageRequest;
use App\Http\Resources\ConversationResource;
use App\Http\Resources\MessageResource;
use App\Models\Conversation;
use App\Services\Helpdesk\HelpdeskService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** Agent side of the helpdesk; the routes are behind the agent middleware. */
class AgentConversationController extends Controller
{
    public function __construct(private readonly HelpdeskService $helpdesk) {}

    public function index(ListConversationsRequest $request): AnonymousResourceCollection
    {
        return ConversationResource::collection($this->helpdesk->listForAgents($request->validated(), $request->user()));
    }

    public function show(Conversation $conversation): ConversationResource
    {
        return new ConversationResource($this->helpdesk->withMessages($conversation)->load('user:id,name'));
    }

    public function claim(Request $request, Conversation $conversation): ConversationResource
    {
        $conversation = $this->helpdesk->claim($conversation, $request->user());

        return new ConversationResource($conversation->load(['user:id,name', 'agent:id,name']));
    }

    public function storeMessage(StoreMessageRequest $request, Conversation $conversation): MessageResource
    {
        Gate::authorize('reply', $conversation);

        return new MessageResource(
            $this->helpdesk->sendAgentMessage($conversation, $request->user(), $request->validated('body')),
        );
    }

    public function close(Request $request, Conversation $conversation): ConversationResource
    {
        Gate::authorize('closeAsAgent', $conversation);

        $conversation = $this->helpdesk->close($conversation, $request->user());

        return new ConversationResource($conversation->load(['user:id,name', 'agent:id,name']));
    }
}
