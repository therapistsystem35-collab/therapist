<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Portal;

use Spatie\LaravelData\Data;

/** One therapist the patient is linked to, with the reports-access state. */
final class HomeRelationshipData extends Data
{
    public function __construct(
        public string $personKey,
        public string $therapistKey,
        public ?string $patientName,
        public ?HomeLatestSessionData $latest,
        public string $encryptedId,
        /** approved, pending, declined or not_applicable */
        public string $status,
        public PortalTherapistData $therapist,
        public bool $isActive,
        public int $caseCount,
        /** Time left to approve: a number and a unit (minute, hour, day), null once expired or not shown. */
        public ?int $countdownValue,
        public ?string $countdownUnit,
        public bool $expired,
    ) {}
}
