<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class VerifyMfaRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'mfa_token' => ['required', 'string', 'max:2048'],
            'code' => ['required', 'string', 'max:32'],
        ];
    }
}
