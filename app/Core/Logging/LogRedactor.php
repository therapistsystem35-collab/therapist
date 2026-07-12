<?php

declare(strict_types=1);

namespace App\Core\Logging;

/**
 * Redacts PHI/PII from structured log and audit payloads before they reach
 * secondary stores (LogBull, audit_logs JSON columns).
 */
final class LogRedactor
{
    /**
     * @param  list<mixed>  $bindings
     * @return array{sql: string, binding_count: int, binding_types: list<string>, time_ms: float|int}
     */
    public static function slowQueryContext(string $sql, array $bindings, float|int $timeMs): array
    {
        return [
            'sql' => $sql,
            'binding_count' => count($bindings),
            'binding_types' => array_map(
                static fn (mixed $binding): string => get_debug_type($binding),
                $bindings,
            ),
            'time_ms' => $timeMs,
        ];
    }

    public static function maskContact(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (str_contains($value, '@')) {
            return self::maskEmail($value);
        }

        if (preg_match('/^\+?[\d\s\-]{7,20}$/', $value) === 1) {
            return self::maskPhone($value);
        }

        return '***';
    }

    public static function maskEmail(string $email): string
    {
        $email = trim($email);

        if ($email === '' || ! str_contains($email, '@')) {
            return '***';
        }

        [$local, $domain] = explode('@', $email, 2);

        if ($local === '') {
            return '***@'.$domain;
        }

        return substr($local, 0, 1).'***@'.$domain;
    }

    public static function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if ($digits === '') {
            return '***';
        }

        $suffix = strlen($digits) >= 2 ? substr($digits, -2) : $digits;

        return '***'.$suffix;
    }
}
