<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

use App\Core\Logging\LogRedactor;
use App\Domains\Automation\DTO\MessageData;

/**
 * Removes the parameters of a WhatsApp send from any text bound for a log, a system_errors row, an
 * audit payload or a failed job: Meta body and button parameters and Twilio content variables. A
 * provider error can echo what it was sent, and those values are codes (booking and password reset
 * OTPs), names, dates and links. Phones, emails and manage link tokens are masked as well.
 *
 * Values shorter than MIN_LENGTH are left alone: they carry nothing and would garble the error
 * text (a "1" would hit every digit of a Graph error code).
 *
 * Only whole values are replaced, never a piece of a longer word: the login_ready button value
 * "login" must not turn the template name into "[redacted]_ready". A value that starts or ends
 * with a letter needs no letter, digit or underscore next to it there; one that starts or ends
 * with a digit needs no digit there, so an OTP inside "code=otp123456" is still caught.
 */
final class WhatsAppParameterRedactor
{
    public const string MASK = '[redacted]';

    private const int MIN_LENGTH = 3;

    /**
     * Every parameter value of the message, both providers.
     *
     * @return list<string>
     */
    public static function parametersOf(MessageData $data): array
    {
        $values = array_values($data->variables);

        if ($data->template !== null) {
            $values = [...$values, ...array_values($data->template->bodyParameters), ...array_values($data->template->buttonParameters)];
        }

        $values = array_map(static fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '', $values);

        // An Arabic half value carries isolate marks; an echo may show it with or without them.
        $values = [...$values, ...array_map(UnicodeIsolate::strip(...), $values)];

        return array_values(array_unique(array_filter($values, static fn (string $value): bool => $value !== '')));
    }

    /**
     * The text with every secret replaced, longest first, as written and as JSON would escape it.
     *
     * @param  list<string>  $secrets
     */
    public static function redact(string $text, array $secrets): string
    {
        $needles = [];

        foreach ($secrets as $secret) {
            $secret = trim($secret);

            if (mb_strlen($secret) < self::MIN_LENGTH) {
                continue;
            }

            $needles[] = $secret;
            $encoded = substr((string) json_encode($secret), 1, -1);

            if ($encoded !== $secret && $encoded !== '') {
                $needles[] = $encoded;
            }
        }

        $needles = array_unique($needles);
        usort($needles, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        if ($needles !== []) {
            $pattern = '/'.implode('|', array_map(self::wholeValuePattern(...), $needles)).'/u';
            // Text that is not valid UTF-8 cannot run a /u pattern: replace everywhere rather than leak.
            $text = preg_replace($pattern, self::MASK, $text) ?? str_replace($needles, self::MASK, $text);
        }

        return LogRedactor::maskSensitiveSubstrings($text);
    }

    private static function wholeValuePattern(string $value): string
    {
        $before = self::neighbourClass(mb_substr($value, 0, 1));
        $after = self::neighbourClass(mb_substr($value, -1));

        return ($before !== null ? "(?<!{$before})" : '')
            .preg_quote($value, '/')
            .($after !== null ? "(?!{$after})" : '');
    }

    /** What may not touch a value on the side where it has this character, or null for anything. */
    private static function neighbourClass(string $edge): ?string
    {
        return match (true) {
            preg_match('/^\p{N}$/u', $edge) === 1 => '\p{N}',
            preg_match('/^[\p{L}_]$/u', $edge) === 1 => '[\p{L}\p{N}_]',
            default => null,
        };
    }
}
