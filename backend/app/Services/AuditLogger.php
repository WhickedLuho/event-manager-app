<?php

namespace App\Services;

use App\Enums\AuditCategory;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Writes security and audit entries synchronously (D-35), so a critical
 * entry cannot be lost in a queue. Secrets are stripped from metadata (D-30).
 */
class AuditLogger
{
    private const SENSITIVE_KEY_PARTS = ['password', 'token', 'secret', 'code', 'recovery', 'authorization', 'cookie', 'api_key'];

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function log(
        AuditCategory $category,
        string $action,
        ?User $user = null,
        ?Model $entity = null,
        array $metadata = [],
    ): AuditLog {
        $request = request();

        return AuditLog::create([
            'category' => $category,
            'user_id' => $user?->id,
            'action' => $action,
            'entity_type' => $entity ? class_basename($entity) : null,
            'entity_id' => $entity?->getKey(),
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 255, '') ?: null,
            'metadata' => $this->sanitize($metadata) ?: null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function sanitize(array $data): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && Str::contains(strtolower($key), self::SENSITIVE_KEY_PARTS)) {
                continue;
            }

            $clean[$key] = is_array($value) ? $this->sanitize($value) : $value;
        }

        return $clean;
    }
}
