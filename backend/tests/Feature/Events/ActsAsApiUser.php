<?php

namespace Tests\Feature\Events;

use App\Models\User;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

trait ActsAsApiUser
{
    /** @return array<string, string> Authorization header with a fresh access token */
    protected function authHeaders(User $user): array
    {
        $headers = ['Authorization' => 'Bearer '.JWTAuth::fromUser($user)];
        $this->resetAuth();

        return $headers;
    }
}
