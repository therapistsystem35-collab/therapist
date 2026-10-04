<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface\Services;

/**
 * Which patient files of one therapist a phone may book for (spec 7.2 step 4, 11.1 step 4.1). Pure
 * read. Patients of other therapists are never matched.
 */
interface IReturningPatientMatcher
{
    /**
     * The file match (spec 7.2 step 4 item 2): the one patients row with this file number that belongs
     * to this therapist, is not soft deleted, and is reachable from the phone (the phone owner's own
     * row, or a dependent through an active guardian link). Null for every other case, for the same
     * cost, so neither the answer nor its timing says which part was wrong.
     */
    public function matchFile(int $therapistId, string $comparablePhone, string $fileNumber): ?int;

    /**
     * The patient is reachable from the phone right now (this therapist, not soft deleted, own file of
     * the phone owner or active guardian link). The re-check at confirm and accept.
     */
    public function isCandidate(int $therapistId, string $comparablePhone, int $patientId): bool;

    /**
     * The file's name masked, for example "Ah***d N.", or null when the patient does not exist.
     */
    public function maskedName(int $patientId): ?string;
}
