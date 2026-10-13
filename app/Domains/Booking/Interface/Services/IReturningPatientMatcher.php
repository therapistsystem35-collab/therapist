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

    /**
     * The phone owner has a file with this therapist: their own non deleted patients row, or an active
     * guardian link to a non deleted patient of this therapist. A new patient request on such a phone is
     * still saved as pending, and the therapist sees the file on it (spec 7.2). Patients of other
     * therapists never count. Pure read.
     */
    public function phoneHasFile(int $therapistId, string $comparablePhone): bool;

    /**
     * The names of this therapist's own files the phone reaches, for the pending sheet hint. Only ever
     * this therapist's patients, never another therapist's and never an account without a file here.
     *
     * @return list<string>
     */
    public function reachableFileNames(int $therapistId, string $comparablePhone): array;

    /**
     * The file numbers (for example "P-0042") of this therapist's own files the phone reaches, for the
     * pending sheet. Same rule as reachableFileNames(): this therapist only, soft deleted files never.
     *
     * @return list<string>
     */
    public function reachableFileNumbers(int $therapistId, string $comparablePhone): array;
}
