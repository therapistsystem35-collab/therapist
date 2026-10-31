<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

/**
 * WhatsApp Content Variables must be single line strings without tabs.
 *
 * Extracted from AppointmentReminderService::sanitizeReminderVariables(). With no length cap
 * (`$maxLength = null`) the output is byte for byte what the reminder code produced, which is how
 * reminders call it. Other callers get the default cap of 200 characters per variable, so a long
 * free text value cannot break a template.
 *
 * Steps per variable: line breaks and tabs become one space, the value is trimmed, runs of five or
 * more spaces collapse to four, an optional cap is applied, and an empty result takes the fallback
 * for that key (or "n/a").
 *
 * A value wrapped in a Unicode isolate pair (the Arabic half of a Meta message, UnicodeIsolate)
 * keeps it: the steps run on the inside and the pair goes back around the result, so a trim or
 * the cap never drops the closing mark and an empty value still gets its fallback.
 */
final class WhatsAppVariableSanitizer
{
    public const int DEFAULT_MAX_LENGTH = 200;

    public const string DEFAULT_FALLBACK = 'n/a';

    /**
     * @param  array<array-key, mixed>  $variables
     * @param  array<string, string>  $fallbacks  value used when a variable ends up empty, by key
     * @return array<string, string>
     */
    public function sanitize(array $variables, array $fallbacks = [], ?int $maxLength = self::DEFAULT_MAX_LENGTH): array
    {
        $clean = [];

        foreach ($variables as $key => $value) {
            $key = (string) $key;
            $isolated = UnicodeIsolate::isWrapped((string) $value);
            $text = trim(str_replace(["\r", "\n", "\t"], ' ', UnicodeIsolate::strip((string) $value)));
            $collapsed = preg_replace('/ {5,}/', '    ', $text);
            $text = is_string($collapsed) ? $collapsed : $text;

            if ($maxLength !== null && mb_strlen($text) > $maxLength) {
                $text = rtrim(mb_substr($text, 0, $maxLength));
            }

            $text = $text !== '' ? $text : ($fallbacks[$key] ?? self::DEFAULT_FALLBACK);
            $clean[$key] = $isolated ? UnicodeIsolate::wrap($text) : $text;
        }

        return $clean;
    }
}
