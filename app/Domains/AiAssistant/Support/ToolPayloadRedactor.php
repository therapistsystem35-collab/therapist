<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

/**
 * Allowlist outbound tool JSON keys (Phase C). Prefer field-by-field builds;
 * this strips accidental denylist keys if a tool returns extras.
 */
final class ToolPayloadRedactor
{
    /** @var list<string> */
    private const DENY_KEYS = [
        'password',
        'password_hash',
        'remember_token',
        'report_email_delivery_token',
        'activation_token',
        'portal_token',
        'signed_url',
        'disk_path',
        'storage_path',
        'path',
        'trace',
        'exception',
    ];

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>|null  $allowKeys  If set, only these top-level keys remain.
     * @return array<string, mixed>
     */
    public static function redact(array $payload, ?array $allowKeys = null): array
    {
        if ($allowKeys !== null) {
            $payload = array_intersect_key($payload, array_flip($allowKeys));
        }

        foreach (self::DENY_KEYS as $key) {
            unset($payload[$key]);
        }

        return $payload;
    }
}
