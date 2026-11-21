<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Support;

use App\Domains\Users\Support\AdminUserFieldGuard;
use App\Domains\Users\Support\PhoneE164Normalizer;

/**
 * Turns a typed or imported phone into the E.164 value stored on a lead. Hand-entered and
 * imported numbers go through the same rules, so both collide on the same phone_digits key.
 */
final class TherapistLeadPhone
{
    public function __construct(
        private readonly PhoneE164Normalizer $phoneNormalizer,
    ) {}

    /**
     * E.164 (+96170123456) or null when the text is not a usable phone number. Accepts
     * international digits with or without "+" or "00", and bare Lebanese local numbers.
     */
    public function toE164(?string $rawPhone): ?string
    {
        $trimmed = trim((string) $rawPhone);

        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^00[1-9]/', $this->phoneNormalizer->digits($trimmed)) === 1 && ! str_starts_with($trimmed, '+')) {
            $trimmed = '+'.substr($this->phoneNormalizer->digits($trimmed), 2);
        }

        $formatted = $this->phoneNormalizer->formatOrBlank($trimmed);

        if ($formatted === null) {
            return null;
        }

        if (! str_starts_with($formatted, '+')) {
            $formatted = $this->phoneNormalizer->normalizeLebaneseLocal($formatted) ?? $formatted;
        }

        return preg_match(AdminUserFieldGuard::E164_PATTERN, $formatted) === 1 ? $formatted : null;
    }

    public function digits(string $e164Phone): string
    {
        return preg_replace('/\D+/', '', $e164Phone) ?? '';
    }

    /**
     * The users.phone_normalized key for this number, used to find therapist accounts.
     */
    public function comparable(string $e164Phone): string
    {
        return $this->phoneNormalizer->comparable($e164Phone);
    }
}
