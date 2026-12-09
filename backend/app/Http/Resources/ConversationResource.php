<?php

namespace App\Http\Resources;

use App\Enums\ConversationStatus;
use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/** @mixin Conversation */
class ConversationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            // Loaded only for agents (queue/list); the owner knows who they are.
            'user' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name]),
            'agent' => $this->agent_id === null ? null : $this->whenLoaded(
                'agent', fn () => ['id' => $this->agent->id, 'name' => $this->agent->name],
            ),
            'waiting_seconds' => $this->status === ConversationStatus::WaitingForAgent && $this->handed_over_at
                ? (int) $this->handed_over_at->diffInSeconds(now())
                : null,
            'last_message' => $this->whenLoaded('latestMessage', fn () => $this->latestMessage === null ? null : [
                'sender_type' => $this->latestMessage->sender_type->value,
                'preview' => Str::limit($this->latestMessage->body, 100),
                'created_at' => $this->latestMessage->created_at->toIso8601ZuluString(),
            ]),
            'handed_over_at' => $this->handed_over_at?->toIso8601ZuluString(),
            'closed_at' => $this->closed_at?->toIso8601ZuluString(),
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'updated_at' => $this->updated_at->toIso8601ZuluString(),
            'messages' => MessageResource::collection($this->whenLoaded('messages')),
        ];
    }
}
