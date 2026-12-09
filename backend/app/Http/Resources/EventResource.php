<?php

namespace App\Http\Resources;

use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Event */
class EventResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        // ISO 8601 in UTC; the SPA shows it in the browser's time zone (D-44).
        return [
            'id' => $this->id,
            'title' => $this->title,
            'occurrence' => $this->occurrence->toIso8601ZuluString(),
            'description' => $this->description,
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'updated_at' => $this->updated_at->toIso8601ZuluString(),
        ];
    }
}
