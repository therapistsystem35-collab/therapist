<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Opt-in Copilot flow tracer (AI_ASSISTANT_DEBUG=true → storage/logs/ai-assistant.log).
 */
final class AiAssistantDebug
{
    private const CHANNEL = 'ai_assistant';

    private const MAX_STRING = 2000;

    private static ?string $traceId = null;

    private static int $turnStartedNs = 0;

    public static function enabled(): bool
    {
        return (bool) config('ai-assistant.debug', false);
    }

    public static function beginTurn(?string $traceId = null): string
    {
        self::$traceId = $traceId ?? (string) Str::uuid();
        self::$turnStartedNs = hrtime(true);

        return self::$traceId;
    }

    public static function endTurn(): void
    {
        self::$traceId = null;
        self::$turnStartedNs = 0;
    }

    public static function traceId(): ?string
    {
        return self::$traceId;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function step(string $step, array $context = []): void
    {
        if (! self::enabled()) {
            return;
        }

        try {
            Log::channel(self::CHANNEL)->debug('ai_assistant.'.$step, array_merge([
                'trace' => self::$traceId,
                'elapsed_ms' => self::elapsedMs(),
            ], self::sanitize($context)));
        } catch (Throwable) {
            // Debug logging must never break Copilot requests (e.g. log file permissions).
        }
    }

    public static function elapsedMs(): ?int
    {
        if (self::$turnStartedNs === 0) {
            return null;
        }

        return (int) ((hrtime(true) - self::$turnStartedNs) / 1_000_000);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private static function sanitize(array $context): array
    {
        $out = [];

        foreach ($context as $key => $value) {
            $out[$key] = self::sanitizeValue($value);
        }

        return $out;
    }

    private static function sanitizeValue(mixed $value): mixed
    {
        if (is_string($value)) {
            return self::truncate($value);
        }

        if (is_array($value)) {
            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

            if ($encoded === false) {
                return '[unencodable]';
            }

            if (strlen($encoded) <= self::MAX_STRING) {
                return $value;
            }

            return self::truncate($encoded);
        }

        return $value;
    }

    private static function truncate(string $value): string
    {
        if (strlen($value) <= self::MAX_STRING) {
            return $value;
        }

        return substr($value, 0, self::MAX_STRING).'…[truncated]';
    }
}
