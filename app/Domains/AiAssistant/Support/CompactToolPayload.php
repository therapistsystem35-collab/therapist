<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

/**
 * Shrinks tool JSON before it is echoed back into the LLM thread.
 */
final class CompactToolPayload
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function compact(array $payload, ?int $maxString = null, ?int $maxList = null): array
    {
        $maxString ??= max(40, (int) config('ai-assistant.max_tool_string_chars', 240));
        $maxList ??= max(1, (int) config('ai-assistant.max_tool_list_items', 8));

        /** @var array<string, mixed> $out */
        $out = self::walk($payload, $maxString, $maxList);

        return $out;
    }

    private static function walk(mixed $value, int $maxString, int $maxList): mixed
    {
        if (is_string($value)) {
            if (mb_strlen($value) <= $maxString) {
                return $value;
            }

            return mb_substr($value, 0, $maxString - 1).'…';
        }

        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value) && count($value) > $maxList) {
            $value = array_slice($value, 0, $maxList);
        }

        $out = [];

        foreach ($value as $key => $child) {
            $out[$key] = self::walk($child, $maxString, $maxList);
        }

        return $out;
    }
}
