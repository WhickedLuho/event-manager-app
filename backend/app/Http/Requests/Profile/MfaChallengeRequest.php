<?php

namespace App\Http\Requests\Profile;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Sensitive MFA changes need the password and a second factor:
 * a TOTP code, or a recovery code when the phone is lost.
 */
class MfaChallengeRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'max:255', 'current_password:api'],
            'code' => ['required', 'string', 'max:32'],
        ];
    }
}
