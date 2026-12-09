<?php

namespace App\Http\Requests\Helpdesk;

use App\Enums\ConversationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListConversationsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(ConversationStatus::class)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
