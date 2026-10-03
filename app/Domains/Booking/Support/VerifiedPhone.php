<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use Carbon\CarbonImmutable;

/**
 * A phone the patient proved by OTP, bound to one therapist (spec 7.2 step 4.7).
 */
final readonly class VerifiedPhone
{
    public function __construct(
        public int $therapistId,
        public string $phoneHash,
        public string $e164,
        public CarbonImmutable $expiresAt,
    ) {}
}
