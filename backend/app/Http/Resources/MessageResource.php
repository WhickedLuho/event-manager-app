<?php

namespace App\Http\Resources;

use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Message */
class MessageResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'conversation_id' => $this->conversation_id,
            'sender_type' => $this->sender_type->value,
            // Bot and system messages have no sender user.
            'sender_name' => $this->sender?->name,
            'body' => $this->body,
            'created_at' => $this->created_at->toIso8601ZuluString(),
        ];
    }
}
