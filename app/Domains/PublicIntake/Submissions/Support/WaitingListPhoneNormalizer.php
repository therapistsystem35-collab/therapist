<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\Submissions\Support;

use App\Domains\Users\Support\PhoneE164Normalizer;

/** Required by the August 2026 migrations that import historical signups. */
final class WaitingListPhoneNormalizer
{
    public function __construct(
        private readonly PhoneE164Normalizer $phoneNormalizer,
    ) {}

    public function digits(string $phone): string
    {
        $canonical = $this->phoneNormalizer->formatOrBlank($this->withDefaultLebanonDialCode($phone));

        if ($canonical === null) {
            return '';
        }

        return preg_replace('/\D+/', '', $canonical) ?? '';
    }

    private function withDefaultLebanonDialCode(string $phone): string
    {
        $trimmed = trim($phone);
        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';

        if ($trimmed === '' || str_starts_with($trimmed, '+')) {
            return $trimmed;
        }

        if (str_starts_with($digits, '961')) {
            return '+'.$digits;
        }

        if (strlen($digits) >= 7 && strlen($digits) <= 9) {
            return '+961'.$digits;
        }

        return $trimmed;
    }
}
