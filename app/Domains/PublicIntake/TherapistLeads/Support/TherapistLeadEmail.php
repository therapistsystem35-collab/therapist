<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Support;

/**
 * The stored form of a lead email: trimmed, lowercase, at most 254 characters, and accepted by
 * FILTER_VALIDATE_EMAIL. A "mailto:" link (as found in spreadsheet hyperlinks) gives its address.
 * Returns null when the text is not a usable address.
 */
final class TherapistLeadEmail
{
    public const int MAX_LENGTH = 254;

    public static function normalize(?string $value): ?string
    {
        $text = trim((string) $value);

        if (preg_match('/^mailto:/i', $text) === 1) {
            $text = rawurldecode(trim((string) strtok(substr($text, 7), '?')));
        }

        $email = mb_strtolower($text);

        if ($email === '' || mb_strlen($email) > self::MAX_LENGTH) {
            return null;
        }

        return filter_var($email, FILTER_VALIDATE_EMAIL) === false ? null : $email;
    }

    /**
     * mailto: link for a normalized address. The local part is percent-encoded so characters
     * such as "?" or "%" cannot add headers to the link.
     */
    public static function mailtoUrl(string $email): string
    {
        $at = strrpos($email, '@');

        if ($at === false) {
            return 'mailto:'.rawurlencode($email);
        }

        return 'mailto:'.rawurlencode(substr($email, 0, $at)).'@'.substr($email, $at + 1);
    }
}
