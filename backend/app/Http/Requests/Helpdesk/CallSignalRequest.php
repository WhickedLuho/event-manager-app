<?php

namespace App\Http\Requests\Helpdesk;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** WebRTC setup message; the payload is passed on as it is, so only its type and size are checked. */
class CallSignalRequest extends FormRequest
{
    private const MAX_PAYLOAD_BYTES = 16384;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', 'in:offer,answer,ice'],
            'payload' => [
                'required',
                'array',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (strlen((string) json_encode($value)) > self::MAX_PAYLOAD_BYTES) {
                        $fail('The payload is too large.');
                    }
                },
            ],
        ];
    }
}
