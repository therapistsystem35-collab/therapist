<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Portal;

use Spatie\LaravelData\Data;

/** A case under one therapist, on the patient's therapist page. Dates are `M j, Y`. */
final class TherapistCaseData extends Data
{
    public function __construct(
        public string $encryptedId,
        public ?string $title,
        /** active, on_hold or closed */
        public string $status,
        public ?string $injuryDate,
        public ?string $endDate,
        public int $sessionCount,
        public ?string $latestSessionDate,
    ) {}
}
