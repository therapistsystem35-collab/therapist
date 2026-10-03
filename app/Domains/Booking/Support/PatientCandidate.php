<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

/**
 * One patient file the verified phone may book for (spec 7.2 step 5.2).
 */
final readonly class PatientCandidate
{
    public function __construct(
        public int $patientId,
        /** For example "Ah***d N.". The only name the public page ever shows. */
        public string $maskedName,
        /** The phone owner's own file, as opposed to a guardian linked dependent. */
        public bool $isOwnFile,
    ) {}
}
