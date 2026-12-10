<?php

namespace App\Services\Auth;

use App\Enums\AuditCategory;
use App\Exceptions\ApiException;
use App\Models\User;
use App\Services\AuditLogger;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

/**
 * TOTP (Google Authenticator compatible) second factor with one-time recovery codes.
 */
class MfaService
{
    private const RECOVERY_CODE_COUNT = 8;

    /** Accept the previous and the next 30-second step as well, for clock drift. */
    private const TOTP_WINDOW = 1;

    public function __construct(
        private readonly Google2FA $google2fa,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Store a new pending secret; MFA is active only after confirm().
     *
     * @return array{secret: string, qr_code: string}
     */
    public function setup(User $user): array
    {
        $this->ensureDisabled($user);

        $secret = $this->google2fa->generateSecretKey(32);
        $user->mfa_secret = $secret;
        $user->mfa_last_used_step = null;
        $user->save();

        $url = $this->google2fa->getQRCodeUrl(config('app.name'), $user->email, $secret);

        return ['secret' => $secret, 'qr_code' => $this->qrCodeDataUri($url)];
    }

    /**
     * Activate MFA with a code from the authenticator app.
     *
     * @return list<string> Recovery codes, shown to the user only this once.
     */
    public function confirm(User $user, string $code): array
    {
        $this->ensureDisabled($user);

        if ($user->mfa_secret === null) {
            throw new ApiException(409, 'MFA_SETUP_REQUIRED', 'Start the MFA setup first.');
        }

        if (! $this->useTotp($user, $code)) {
            throw $this->invalidCode();
        }

        return DB::transaction(function () use ($user) {
            $user->mfa_enabled_at = now();
            $user->save();
            $this->audit->log(AuditCategory::Security, 'auth.mfa.enabled', $user);

            return $this->replaceRecoveryCodes($user);
        });
    }

    /** Turn MFA off; the caller ends every session of the user. */
    public function disable(User $user, string $code): void
    {
        $this->ensureEnabled($user);
        $this->verifyOrFail($user, $code);

        DB::transaction(function () use ($user) {
            $user->mfa_secret = null;
            $user->mfa_enabled_at = null;
            $user->mfa_last_used_step = null;
            $user->save();
            $user->recoveryCodes()->delete();
            $this->audit->log(AuditCategory::Security, 'auth.mfa.disabled', $user);
        });
    }

    /** @return list<string> New recovery codes; the old ones stop working. */
    public function regenerateRecoveryCodes(User $user, string $code): array
    {
        $this->ensureEnabled($user);
        $this->verifyOrFail($user, $code);

        return DB::transaction(function () use ($user) {
            $this->audit->log(AuditCategory::Security, 'auth.mfa.recovery_codes_regenerated', $user);

            return $this->replaceRecoveryCodes($user);
        });
    }

    /** Check a TOTP or recovery code; either can be used only once. */
    public function verify(User $user, string $code): bool
    {
        $code = $this->normalize($code);
        $valid = preg_match('/^\d{6}$/', $code) === 1
            ? $this->useTotp($user, $code)
            : $this->useRecoveryCode($user, $code);

        if (! $valid) {
            $this->audit->log(AuditCategory::Security, 'auth.mfa.failed', $user);
        }

        return $valid;
    }

    private function verifyOrFail(User $user, string $code): void
    {
        if (! $this->verify($user, $code)) {
            throw $this->invalidCode();
        }
    }

    /**
     * Valid only for a time step newer than the last accepted one, so a code cannot be replayed.
     * The conditional update keeps this true even for two requests at the same time.
     */
    private function useTotp(User $user, string $code): bool
    {
        $step = $this->google2fa->verifyKeyNewer(
            $user->mfa_secret,
            $this->normalize($code),
            $user->mfa_last_used_step ?? 0,
            self::TOTP_WINDOW,
        );

        if ($step === false) {
            return false;
        }

        $updated = User::whereKey($user->id)
            ->where(fn ($query) => $query->whereNull('mfa_last_used_step')->orWhere('mfa_last_used_step', '<', $step))
            ->update(['mfa_last_used_step' => $step]);

        $user->mfa_last_used_step = $step;

        return $updated === 1;
    }

    private function useRecoveryCode(User $user, string $code): bool
    {
        $used = $user->recoveryCodes()
            ->where('code_hash', $this->hashRecoveryCode($code))
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        if ($used === 1) {
            $this->audit->log(AuditCategory::Security, 'auth.mfa.recovery_code_used', $user);
        }

        return $used === 1;
    }

    /** @return list<string> */
    private function replaceRecoveryCodes(User $user): array
    {
        $user->recoveryCodes()->delete();

        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $code = Str::upper(Str::random(10));
            $user->recoveryCodes()->create(['code_hash' => $this->hashRecoveryCode($code)]);
            $codes[] = substr($code, 0, 5).'-'.substr($code, 5);
        }

        return $codes;
    }

    /** SHA-256 is enough here: the codes are long random values, not user-chosen passwords. */
    private function hashRecoveryCode(string $code): string
    {
        return hash('sha256', $code);
    }

    /** Ignore spaces, dashes and letter case, as users type codes in many ways. */
    private function normalize(string $code): string
    {
        return Str::upper(str_replace([' ', '-'], '', $code));
    }

    private function qrCodeDataUri(string $url): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200), new SvgImageBackEnd)))->writeString($url);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    private function ensureDisabled(User $user): void
    {
        if ($user->hasMfaEnabled()) {
            throw new ApiException(409, 'MFA_ALREADY_ENABLED', 'MFA is already enabled.');
        }
    }

    private function ensureEnabled(User $user): void
    {
        if (! $user->hasMfaEnabled()) {
            throw new ApiException(409, 'MFA_NOT_ENABLED', 'MFA is not enabled.');
        }
    }

    private function invalidCode(): ValidationException
    {
        return ValidationException::withMessages(['code' => 'The code is invalid.']);
    }
}
