<?php

namespace App\Http\Requests\Helpdesk;

use Illuminate\Foundation\Http\FormRequest;

class ListMessagesRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Last message id the client has; used to resync after a WebSocket reconnect.
            'after_id' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
