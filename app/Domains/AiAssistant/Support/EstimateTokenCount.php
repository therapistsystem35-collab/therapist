<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

/**
 * Rough token estimate from UTF-8 byte/char length (chars / 4).
 */
final class EstimateTokenCount
{
    public static function fromText(string $text): int
    {
        $len = mb_strlen($text);

        return max(0, (int) ceil($len / 4));
    }

    /**
     * @param  array<mixed>|list<mixed>  $data
     */
    public static function fromJson(array $data): int
    {
        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE);

        if (! is_string($encoded)) {
            return 0;
        }

        return self::fromText($encoded);
    }
}
