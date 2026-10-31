<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

/**
 * A Unicode first strong isolate pair (U+2068 … U+2069) around one WhatsApp parameter in the
 * Arabic half of a message. Inside the right to left paragraph the value keeps its own direction:
 * "123 Hamra Street, Beirut" and "+961 70 111 111" no longer have their numbers and signs moved.
 */
final class UnicodeIsolate
{
    public const string START = "\u{2068}";

    public const string END = "\u{2069}";

    public static function wrap(string $text): string
    {
        return self::START.$text.self::END;
    }

    public static function isWrapped(string $text): bool
    {
        return strlen($text) >= strlen(self::START.self::END)
            && str_starts_with($text, self::START)
            && str_ends_with($text, self::END);
    }

    /** The text without its surrounding pair, if it has one. */
    public static function strip(string $text): string
    {
        return self::isWrapped($text) ? substr($text, strlen(self::START), -strlen(self::END)) : $text;
    }
}
