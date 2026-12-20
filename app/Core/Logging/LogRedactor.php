<?php

declare(strict_types=1);

namespace App\Core\Logging;

/**
 * Redacts PHI/PII from structured log and audit payloads before they reach
 * secondary stores (system_errors, audit_logs JSON columns).
 */
final class LogRedactor
{
    private const int MAX_TRACE_LENGTH = 65000;

    /**
     * @return array{
     *     exception_class: class-string,
     *     message: string,
     *     file: string,
     *     line: int,
     *     trace: string,
     *     url: ?string,
     *     user_id: ?int
     * }
     */
    public static function exceptionContext(\Throwable $e, ?string $url, ?int $userId): array
    {
        $message = $e->getMessage();
        if ($message === '') {
            $message = $e::class;
        }

        $trace = self::maskSensitiveSubstrings(self::traceWithoutArguments($e));
        if (strlen($trace) > self::MAX_TRACE_LENGTH) {
            $trace = substr($trace, 0, self::MAX_TRACE_LENGTH);
        }

        return [
            'exception_class' => $e::class,
            'message' => self::maskSensitiveSubstrings($message),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $trace,
            'url' => $url === null ? null : self::maskManageLinkToken($url),
            'user_id' => $userId,
        ];
    }

    /**
     * The trace in getTraceAsString() form, minus the call arguments. With zend.exception_ignore_args off
     * (the PHP default) those hold whatever was passed: a patient name, a phone with no +, a token.
     */
    private static function traceWithoutArguments(\Throwable $e): string
    {
        $lines = [];

        foreach ($e->getTrace() as $i => $frame) {
            $where = isset($frame['file']) ? $frame['file'].'('.($frame['line'] ?? 0).')' : '[internal function]';
            $lines[] = '#'.$i.' '.$where.': '.($frame['class'] ?? '').($frame['type'] ?? '').($frame['function'] ?? '').'()';
        }

        $lines[] = '#'.count($lines).' {main}';

        return implode("\n", $lines);
    }

    public static function maskSensitiveSubstrings(string $value): string
    {
        $value = preg_replace_callback(
            '/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/',
            static fn (array $matches): string => self::maskEmail($matches[0]),
            $value,
        ) ?? $value;

        $value = preg_replace_callback(
            '/\+[\d\s\-]{7,20}/',
            static fn (array $matches): string => self::maskPhone($matches[0]),
            $value,
        ) ?? $value;

        return self::maskManageLinkToken($value);
    }

    /**
     * The online booking manage link carries its secret in the path (/booking/{token}). Wherever a URL or
     * a message ends up in a log or an error row, the secret is replaced.
     */
    public static function maskManageLinkToken(string $value): string
    {
        return preg_replace('#(/booking/)[A-Za-z0-9_-]{40,}#', '$1[token]', $value) ?? $value;
    }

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
