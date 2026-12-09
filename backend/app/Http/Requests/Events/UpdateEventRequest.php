<?php

namespace App\Http\Requests\Events;

use Illuminate\Foundation\Http\FormRequest;

class UpdateEventRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Only the description can change (K-07); sending anything else is an explicit error.
            'description' => ['present', 'nullable', 'string', 'max:5000'],
            'title' => ['prohibited'],
            'occurrence' => ['prohibited'],
        ];
    }
}
