<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface\Services;

use App\Domains\Booking\Support\PatientCandidate;

/**
 * Which patient files of one therapist a verified phone may book for
 * (spec 7.2 step 5.2, 11.1 step 4.1). Pure read. Callers must only use it after
 * the phone passed OTP: it reveals masked names.
 */
interface IReturningPatientMatcher
{
    /**
     * @return list<PatientCandidate>
     */
    public function candidatesFor(int $therapistId, string $comparablePhone): array;

    /**
     * Strict: the patient is a candidate right now (this therapist, not soft
     * deleted, own file of the phone owner or active guardian link).
     */
    public function isCandidate(int $therapistId, string $comparablePhone, int $patientId): bool;

    /**
     * Lenient: the patient would have been a candidate a moment ago, so a soft
     * deletion between step 5 and submit still counts (edge 43). Ids of other
     * therapists or unreachable patients are never plausible.
     */
    public function isPlausible(int $therapistId, string $comparablePhone, int $patientId): bool;
}
