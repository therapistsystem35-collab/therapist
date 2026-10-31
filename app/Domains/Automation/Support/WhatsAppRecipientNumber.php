<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

use App\Domains\Users\Support\PhoneE164Normalizer;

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

        return preg_match(self::E164_PATTERN, $formatted) === 1 ? $formatted : null;
    }
}
