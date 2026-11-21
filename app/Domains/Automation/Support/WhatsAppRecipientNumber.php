<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\PhoneNumberRules;

/**
 * Turns a stored phone into the E.164 number a WhatsApp send needs, for the send only. Nothing is
 * written back. A "whatsapp:" prefix is dropped. A bare Lebanese local number (03 123 456,
 * 71 123 456) becomes +961. Anything else that is not E.164 is refused (null), so a legacy value
 * never reaches a number in the wrong country.
 */
final class WhatsAppRecipientNumber
{
    private const string E164_PATTERN = '/^\+[1-9]\d{6,14}$/';

    public function __construct(private readonly PhoneE164Normalizer $normalizer) {}

    public function toE164(?string $phone): ?string
    {
        $formatted = $this->formatted($phone);

        if ($formatted === null || preg_match(self::E164_PATTERN, $formatted) !== 1 || PhoneNumberRules::isLebanonLandline($formatted)) {
            return null;
        }

        return $formatted;
    }

    /** True when toE164 refuses the number only because it is a Lebanese landline (valid format, no WhatsApp). */
    public function isLandline(?string $phone): bool
    {
        $formatted = $this->formatted($phone);

        return $formatted !== null
            && preg_match(self::E164_PATTERN, $formatted) === 1
            && PhoneNumberRules::isLebanonLandline($formatted);
    }

    private function formatted(?string $phone): ?string
    {
        $raw = trim((string) $phone);

        if (str_starts_with($raw, 'whatsapp:')) {
            $raw = substr($raw, strlen('whatsapp:'));
        }

        $formatted = $this->normalizer->formatOrBlank($raw);

        if ($formatted === null) {
            return null;
        }

        if (! str_starts_with($formatted, '+')) {
            $formatted = $this->normalizer->normalizeLebaneseLocal($formatted) ?? $formatted;
        }

        return $formatted;
    }
}
