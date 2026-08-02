<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use DateTimeImmutable;
use Throwable;

/**
 * Normalizes LLM chat replies for plain bubbles (no markdown, readable line breaks).
 */
final class CopilotChatText
{
    public static function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = trim($text);

        if ($text === '') {
            return '';
        }

        // Strip bold / italic markers the model often emits.
        $text = preg_replace('/\*\*(.+?)\*\*/us', '$1', $text) ?? $text;
        $text = preg_replace('/__(.+?)__/us', '$1', $text) ?? $text;
        $text = preg_replace('/(?<!\*)\*(?!\*)(.+?)(?<!\*)\*(?!\*)/us', '$1', $text) ?? $text;
        $text = preg_replace('/(?<!_)_(?!_)(.+?)(?<!_)_(?!_)/us', '$1', $text) ?? $text;

        // Headings → plain lines.
        $text = preg_replace('/^#{1,6}\s*/mu', '', $text) ?? $text;

        // Inline " - Name: … - Phone: …" dumps → one field per line.
        $text = preg_replace(
            '/\s+-\s+(?=[\p{L}][\p{L}\p{N}\s\/\-]{0,40}:)/u',
            "\n• ",
            $text,
        ) ?? $text;

        // Markdown list markers at line start → bullet.
        $text = preg_replace('/^\s*[-*+]\s+/mu', '• ', $text) ?? $text;
        $text = preg_replace('/^\s*\d+\.\s+/mu', '• ', $text) ?? $text;

        // Inline code backticks.
        $text = str_replace('`', '', $text);

        // Prefer readable dates over ISO (YYYY-MM-DD).
        $text = preg_replace_callback(
            '/\b(\d{4})-(\d{2})-(\d{2})\b/',
            static function (array $matches): string {
                try {
                    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $matches[0]);

                    if ($date === false) {
                        return $matches[0];
                    }

                    return $date->format('j M Y');
                } catch (Throwable) {
                    return $matches[0];
                }
            },
            $text,
        ) ?? $text;

        // Break before a trailing follow-up question glued to the last field.
        $text = preg_replace(
            '/\s+(?=(?:Would you|Do you|Anything else|Let me know|Need anything|Shall I)\b)/iu',
            "\n\n",
            $text,
        ) ?? $text;

        // Collapse runaway blank lines; keep paragraph breaks.
        $text = preg_replace("/\n{3,}/u", "\n\n", $text) ?? $text;
        $text = trim($text);

        return self::trimToMaxChars($text);
    }

    private static function trimToMaxChars(string $text): string
    {
        $max = max(80, (int) config('ai-assistant.max_reply_chars', 600));

        if (mb_strlen($text) <= $max) {
            return $text;
        }

        $slice = mb_substr($text, 0, $max);
        $breakAt = max(
            mb_strrpos($slice, "\n") ?: 0,
            mb_strrpos($slice, '. ') ?: 0,
            mb_strrpos($slice, '? ') ?: 0,
        );

        if ($breakAt >= (int) ($max * 0.5)) {
            $slice = mb_substr($slice, 0, $breakAt + 1);
        }

        return rtrim($slice)."…";
    }
}
