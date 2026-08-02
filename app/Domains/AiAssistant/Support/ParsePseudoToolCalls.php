<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use App\Domains\AiAssistant\DTO\ToolCallData;
use Illuminate\Support\Str;

/**
 * Some Workers AI models emit tool calls as plain text instead of OpenAI tool_calls.
 */
final class ParsePseudoToolCalls
{
    /**
     * @return list<ToolCallData>
     */
    public static function fromAssistantText(?string $text): array
    {
        if ($text === null || trim($text) === '') {
            return [];
        }

        $calls = [];

        $patterns = [
            // <|tool_call|>call:name{...}<|tool_call|> or <|toolcall>...
            '/<\|?\s*tool_?calls?\s*\|?>\s*(?:call:)?([A-Za-z_][A-Za-z0-9_]*)\s*(\{.*?\})\s*<\|?\s*tool_?calls?\s*\|?>/isu',
            '/<\|?\s*tool_?calls?\s*\|?>\s*(?:call:)?([A-Za-z_][A-Za-z0-9_]*)\s*(\{.*?\})/isu',
            // call:name{...}
            '/\bcall:([A-Za-z_][A-Za-z0-9_]*)\s*(\{[^{}]*\})/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER) === false) {
                continue;
            }

            foreach ($matches as $match) {
                $name = ToolNameAlias::resolve((string) ($match[1] ?? ''));
                $args = self::parseArgs((string) ($match[2] ?? '{}'));

                if ($name === '') {
                    continue;
                }

                $calls[] = new ToolCallData((string) Str::uuid(), $name, $args);
            }

            if ($calls !== []) {
                break;
            }
        }

        return $calls;
    }

    public static function stripMarkup(string $text): string
    {
        $text = preg_replace('/<\|?[^|>]*tool_?calls?[^|>]*\|?>/iu', '', $text) ?? $text;
        $text = preg_replace('/\bcall:[A-Za-z_][A-Za-z0-9_]*\s*\{[^{}]*\}/u', '', $text) ?? $text;
        $text = preg_replace('/\|+/u', '', $text) ?? $text;
        $text = preg_replace("/\n{3,}/u", "\n\n", $text) ?? $text;

        return trim($text);
    }

    public static function isOnlyToolMarkup(string $text): bool
    {
        $stripped = self::stripMarkup($text);

        return $stripped === '' && self::fromAssistantText($text) !== [];
    }

    /**
     * @return array<string, mixed>
     */
    private static function parseArgs(string $raw): array
    {
        $raw = trim($raw);
        $decoded = json_decode($raw, true);

        if (is_array($decoded)) {
            return self::normalizeArgKeys($decoded);
        }

        // Loose {patientid:1, file_no:"P-0001"} → JSON-ish
        $jsonish = preg_replace('/([{\s,])([A-Za-z_][A-Za-z0-9_]*)\s*:/u', '$1"$2":', $raw) ?? $raw;
        $decoded = json_decode($jsonish, true);

        if (is_array($decoded)) {
            return self::normalizeArgKeys($decoded);
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private static function normalizeArgKeys(array $args): array
    {
        $out = [];

        foreach ($args as $key => $value) {
            $normalized = match (strtolower((string) $key)) {
                'patientid', 'patient_id' => 'patient_id',
                'fileno', 'file_no', 'file' => 'file_no',
                'caseid', 'case_id' => 'case_id',
                'sessionid', 'session_id' => 'session_id',
                default => (string) $key,
            };
            $out[$normalized] = $value;
        }

        return $out;
    }
}
