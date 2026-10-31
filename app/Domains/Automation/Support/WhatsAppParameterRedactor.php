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

        return array_values(array_filter(
            array_map(static fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '', $values),
            static fn (string $value): bool => $value !== '',
        ));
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
            $text = str_replace($needles, self::MASK, $text);
        }

        return LogRedactor::maskSensitiveSubstrings($text);
    }
}
