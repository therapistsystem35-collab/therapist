<?php

declare(strict_types=1);

namespace App\Core\ExceptionHandling;

use App\Core\Logging\LogRedactor;
use App\Domains\System_Loggings\Actions\RecordSystemErrorAction;
use App\Domains\System_Loggings\DTO\RecordSystemErrorData;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Shared ops error sink: persists to system_errors and mirrors to the default
 * file log channel. Safe to call from catch blocks — never throws.
 */
final class SystemErrorReporter
{
    /**
     * @param  array<string, mixed>  $context
     */
    public static function report(
        string $event,
        string $level = 'error',
        array $context = [],
        ?Throwable $exception = null,
    ): void {
        $url = null;
        $userId = null;

        try {
            $url = self::resolveUrl($context);
            $userId = self::resolveUserId($context);
            $messageStackTrace = self::buildMessageStackTrace($event, $context, $exception);

            app(RecordSystemErrorAction::class)->execute(new RecordSystemErrorData(
                messageStackTrace: $messageStackTrace,
                url: $url,
                userId: $userId,
            ));
        } catch (Throwable) {
            // DB persistence must never block the file-log mirror below.
        }

        try {
            $logContext = $context;
            if ($exception !== null) {
                $logContext = array_merge(
                    LogRedactor::exceptionContext($exception, $url, $userId),
                    $logContext,
                );
            }

            match (strtolower($level)) {
                'debug' => Log::debug($event, $logContext),
                'info' => Log::info($event, $logContext),
                'notice' => Log::notice($event, $logContext),
                'warning' => Log::warning($event, $logContext),
                'critical' => Log::critical($event, $logContext),
                'alert' => Log::alert($event, $logContext),
                'emergency' => Log::emergency($event, $logContext),
                default => Log::error($event, $logContext),
            };
        } catch (Throwable) {
            // Reporter must never mask the original failure or crash the request.
        }
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private static function buildMessageStackTrace(string $event, array $context, ?Throwable $exception): string
    {
        $parts = ['['.$event.']'];

        if ($exception !== null) {
            $ctx = LogRedactor::exceptionContext($exception, null, null);
            $parts[] = $ctx['exception_class'].': '.$ctx['message'];
            $parts[] = $ctx['file'].':'.$ctx['line'];
            $parts[] = $ctx['trace'];
        }

        $safeContext = self::redactContext($context);
        unset($safeContext['url'], $safeContext['user_id']);

        if ($safeContext !== []) {
            $encoded = json_encode(
                $safeContext,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR,
            );
            if (is_string($encoded) && $encoded !== '' && $encoded !== '[]' && $encoded !== '{}') {
                $parts[] = $encoded;
            }
        }

        $body = implode("\n", array_filter($parts, static fn (string $part): bool => $part !== ''));

        if (strlen($body) > 65000) {
            return substr($body, 0, 65000);
        }

        return $body;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private static function redactContext(array $context): array
    {
        $redacted = [];

        foreach ($context as $key => $value) {
            $keyString = (string) $key;

            if (is_string($value)) {
                $redacted[$keyString] = LogRedactor::maskSensitiveSubstrings($value);
                continue;
            }

            if (is_int($value) || is_float($value) || is_bool($value) || $value === null) {
                $redacted[$keyString] = $value;
                continue;
            }

            if (is_array($value)) {
                $redacted[$keyString] = self::redactContext($value);
                continue;
            }

            if ($value instanceof Throwable) {
                $redacted[$keyString] = LogRedactor::exceptionContext($value, null, null);
                continue;
            }

            $redacted[$keyString] = LogRedactor::maskSensitiveSubstrings(get_debug_type($value));
        }

        return $redacted;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private static function resolveUrl(array $context): ?string
    {
        if (isset($context['url']) && is_string($context['url']) && $context['url'] !== '') {
            return LogRedactor::maskSensitiveSubstrings($context['url']);
        }

        try {
            $request = request();
        } catch (Throwable) {
            return null;
        }

        if ($request === null || ! method_exists($request, 'fullUrl')) {
            return null;
        }

        try {
            $url = (string) $request->fullUrl();
        } catch (Throwable) {
            return null;
        }

        return $url !== '' ? $url : null;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private static function resolveUserId(array $context): ?int
    {
        if (array_key_exists('user_id', $context) && $context['user_id'] !== null) {
            return (int) $context['user_id'];
        }

        try {
            $id = auth()->id();
        } catch (Throwable) {
            return null;
        }

        return $id !== null ? (int) $id : null;
    }
}
