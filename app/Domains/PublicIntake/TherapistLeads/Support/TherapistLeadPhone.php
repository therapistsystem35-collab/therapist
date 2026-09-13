<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Support;

use App\Domains\Patients\Support\PhoneE164Normalizer;

final class TherapistLeadPhone
{
    public function __construct(
        private readonly PhoneE164Normalizer $phoneNormalizer,
    ) {}

    public function normalize(string $rawPhone): string
    {
        $normalized = $this->phoneNormalizer->formatOrBlank(trim($rawPhone));

        return $normalized ?? '';
    }

    public function digits(string $e164Phone): string
    {
        return preg_replace('/\D+/', '', $e164Phone) ?? '';
    }
}
