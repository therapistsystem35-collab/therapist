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
     * The live files of this therapist the phone reaches (the owner's own first, then dependents through an
     * active guardian link), for the pending sheet and the accept choices. Only ever this therapist's
     * patients, never another therapist's, never an account without a file here, never a soft deleted file.
     *
     * @return list<array{id: int, name: string, fileNo: string, own: bool}>
     */
    public function reachableFiles(int $therapistId, string $comparablePhone, int $limit): array;

    /**
     * The patient when it is a soft deleted file of this therapist (edge 35), else null.
     *
     * @return array{id: int, userId: int, name: string, fileNo: string}|null
     */
    public function removedFile(int $therapistId, int $patientId): ?array;

    /**
     * The soft deleted file of this therapist the phone would reach if it were live: the owner's own, else
     * a dependent's whose guardian link to the owner is still active. Null when there is none.
     *
     * @return array{id: int, userId: int, name: string, fileNo: string}|null
     */
    public function removedFileForPhone(int $therapistId, string $comparablePhone): ?array;
}
