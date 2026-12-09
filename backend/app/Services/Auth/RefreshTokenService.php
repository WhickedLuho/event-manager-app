<?php

namespace App\Services\Auth;

use App\Enums\AuditCategory;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Opaque refresh tokens with rotation and reuse detection (D-42).
 * Only the SHA-256 hash is stored; the plain value lives in the HttpOnly cookie.
 */
class RefreshTokenService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Start a new token family (login, password change). Returns the plain token. */
    public function issue(User $user): string
    {
        return $this->create($user, (string) Str::uuid());
    }

    /**
     * Exchange a valid refresh token for a new one in the same family.
     *
     * @return array{0: User, 1: string} The owner and the new plain token.
     *
     * @throws AuthenticationException
     */
    public function rotate(string $plain): array
    {
        // The transaction only decides; the exception is thrown afterwards so a
        // family revocation (reuse detection) is committed, not rolled back.
        $result = DB::transaction(function () use ($plain) {
            $token = RefreshToken::where('token_hash', $this->hash($plain))->lockForUpdate()->first();

            if ($token === null || $token->expires_at->isPast()) {
                return null;
            }

            if ($token->revoked_at !== null) {
                $this->revokeFamily($token->family_id);

                return ['reused' => $token->user];
            }

            $token->update(['revoked_at' => now()]);

            return ['rotated' => [$token->user, $this->create($token->user, $token->family_id)]];
        });

        if (isset($result['reused'])) {
            $this->audit->log(AuditCategory::Security, 'auth.token.reuse_detected', $result['reused']);
        }

        if (! isset($result['rotated'])) {
            throw new AuthenticationException;
        }

        return $result['rotated'];
    }

    /** Revoke the whole family of the given token (logout). Unknown or foreign tokens are ignored. */
    public function revokeFamilyOf(User $user, string $plain): void
    {
        $familyId = RefreshToken::where('token_hash', $this->hash($plain))->where('user_id', $user->id)->value('family_id');

        if ($familyId !== null) {
            $this->revokeFamily($familyId);
        }
    }

    /** Revoke every refresh token of the user (password change or reset). */
    public function revokeAllFor(User $user): void
    {
        $user->refreshTokens()->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    private function create(User $user, string $familyId): string
    {
        $plain = bin2hex(random_bytes(64));

        $user->refreshTokens()->create([
            'family_id' => $familyId,
            'token_hash' => $this->hash($plain),
            'expires_at' => now()->addDays(config('auth.refresh_token.ttl_days')),
        ]);

        return $plain;
    }

    private function revokeFamily(string $familyId): void
    {
        RefreshToken::where('family_id', $familyId)->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    private function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }
}
