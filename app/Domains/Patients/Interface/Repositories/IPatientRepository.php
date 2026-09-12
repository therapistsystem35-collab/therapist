<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Repositories;

use App\Domains\Patients\DTO\Patient\PatientHardDeleteSummary;
use App\Domains\Patients\DTO\Patient\PendingFollowUpData;
use App\Domains\Patients\DTO\Patient\PhysioPatientListFilterData;
use App\Domains\Patients\DTO\Patient\RelationshipClinicalDataCounts;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;

interface IPatientRepository
{
    /**
     * Paginated patient list for the physio panel.
     *
     * `$therapistUserId` is the therapist's `users.id` so the implementation
     * can scope directly via `patients.therapist_id` without an extra lookup.
     *
     * `$cursor` is an explicit Cursor object (NOT pulled from the
     * request). The Livewire page owns the cursor as component state
     * and threads it in on every render; relying on the request would
     * regress to the URL-based pagination that caused the
     * /physio-dashboard/physio-dashboard/... double-path 404.
     *
     * Returns a CursorPaginator because the list can hold thousands of
     * rows per therapist; offset pagination and ->get() are both
     * forbidden here.
     */
    public function listForTherapist(
        int $therapistUserId,
        PhysioPatientListFilterData $filters = new PhysioPatientListFilterData(),
        int $perPage = 20,
        ?Cursor $cursor = null,
    ): CursorPaginator;

    /**
     * Total matching row count for the given filter combination.
     *
     * Cursor pagination intentionally skips COUNT(*) at the keyset
     * level (that is what keeps page seeks O(log n) at any depth),
     * but the UI still needs "Showing 21–40 of 1,006 patients". This
     * is a separate, single, indexed COUNT(*) — at the current scale
     * (≤ low thousands per therapist) it runs in a couple of
     * milliseconds against `idx_patients_therapist_id`.
     *
     * Filters MUST mirror listForTherapist exactly; otherwise the
     * "of N" total drifts from the rows actually returned.
     */
    public function countForTherapist(
        int $therapistUserId,
        PhysioPatientListFilterData $filters = new PhysioPatientListFilterData(),
    ): int;

    /**
     * Daily count of patients created per date for usage trend charts.
     *
     * @return array<string, int> keyed by Y-m-d
     */
    public function dailyCreatedSeriesForTherapist(int $therapistUserId, Carbon $from, Carbon $to): array;

    /**
     * Most-recent patients for the dashboard "Recent Patients" panel.
     * Always bounded by `$limit`; never paginated.
     */
    public function recentForTherapist(int $therapistUserId, int $limit = 5): Collection;

    /**
     * Overdue open cases for the therapist dashboard.
     *
     * @return SupportCollection<int, PendingFollowUpData>
     */
    public function findPendingFollowUpsForTherapist(
        int $therapistUserId,
        int $limit = 6,
    ): SupportCollection;

    /**
     * Complete overdue-open-case list for a therapist report.
     *
     * @return SupportCollection<int, PendingFollowUpData>
     */
    public function findAllPendingFollowUpsForTherapist(int $therapistUserId): SupportCollection;

    public function searchDropdown(int $therapistUserId, ?string $term = null, int $limit = 5): SupportCollection;

    /**
     * Full system list of patient accounts eligible for Add Patient
     * search. Includes every non-deleted user with role=patient (e.g.
     * guardian-only accounts without their own patients row) plus any
     * orphan user_id still referenced by a non-deleted patients row.
     * Backs the physio modal — filters in-memory across phone / name /
     * DOB / email with fuzzy matching the database cannot express cleanly.
     *
     * Implementations MUST cache this result and the cache MUST be
     * invalidated whenever a new patient is created (see
     * `App\Domains\Patients\Services\PatientService::createForTherapist`).
     */
    public function allUsersWithPatients(): Collection;

    public function findForTherapist(int $patientId, int $therapistUserId): ?Patient;

    /**
     * Active (non-revoked) guardian links for a patient, oldest first.
     *
     * @return \Illuminate\Support\Collection<int, \App\Domains\Patients\Models\GuardianPatient>
     */
    public function listActiveGuardianLinksForPatient(int $patientId): \Illuminate\Support\Collection;

    /**
     * First active guardian link for handoff modal copy (oldest by created_at).
     */
    public function firstActiveGuardianLinkForPatient(int $patientId): ?\App\Domains\Patients\Models\GuardianPatient;

    /**
     * Whether a patients row already links `$userId` to `$therapistUserId`.
     * Admin Add Patient duplicate checks must pass `$withoutGlobalScopes = true`
     * so soft-deleted / scoped rows still count as "already assigned".
     */
    public function therapistLinkExists(
        int $userId,
        int $therapistUserId,
        bool $withoutGlobalScopes = false,
    ): bool;

    public function therapistOwnsPatient(int $patientId, int $therapistUserId): bool;

    /**
     * Resolve a patient by id scoped directly to a therapist `users.id`.
     * Used by deactivate/reactivate flows where the caller already knows
     * the owning therapist user id.
     */
    public function findByOwningTherapist(int $patientId, int $therapistUserId): ?Patient;

    /**
     * Count of patients with at least one open case (`active` or `on_hold`)
     * owned by the given therapist user. Powers physio Open Cases / Active
     * patients stat cards (Redis-cached, 60s TTL).
     */
    public function countOpenCasesForTherapist(int $therapistUserId): int;

    /**
     * Count of patients who had at least one open case as of `$asOf`
     * (injury_date ≤ asOf and end_date null or > asOf). Used for
     * period-over-period Active patients trends — not cached (point-in-time
     * historical; callers are analytics reads).
     */
    public function countOpenCasesForTherapistAsOf(int $therapistUserId, CarbonInterface $asOf): int;

    /**
     * Count of patients whose open-case window overlaps [$from, $to]
     * (injury_date ≤ to AND end_date null or ≥ from). Powers Analytics
     * Active patients when the period filter changes.
     */
    public function countPatientsWithOpenCaseDuring(
        int $therapistUserId,
        CarbonInterface $from,
        CarbonInterface $to,
    ): int;

    /**
     * Count of patients with no open cases (all closed and/or zero cases).
     */
    public function countClosedCasesForTherapist(int $therapistUserId): int;

    public function patientUserEmailExists(string $email): bool;

    public function patientFileNoExists(string $fileNo): bool;

    /**
     * Acquire the transaction-scoped Postgres advisory lock that serializes
     * clinic-wide `file_no` generation. Must be the first statement inside the
     * patient-create `DB::transaction()` so generate + insert share the lock.
     * No-op on non-pgsql drivers.
     */
    public function acquireFileNoGenerationLock(): void;

    /**
     * Next clinic-wide file number (`P-XXXX`): highest existing `P-%` + 1.
     * Callers must hold {@see acquireFileNoGenerationLock()} in the same transaction.
     */
    public function generateFileNo(): string;

    /**
     * Find the (user_id, therapist_id) patients row including soft-deleted,
     * restoring it when trashed. Shared by therapist and admin create paths
     * so both honor the unique constraint without duplicated lookup logic.
     */
    public function findOrRestoreTherapistLink(int $userId, int $therapistUserId): ?Patient;

    public function createPatientUser(array $attributes): User;

    public function createPatientRecord(array $attributes): Patient;

    public function findWithUser(int $patientId): Patient;

    public function updateProfileDetails(Patient $patient, array $attributes): Patient;

    /**
     * Therapist-owned patients for the appointment create typeahead.
     * Bounded list ordered by name — Alpine filters client-side on focus/type.
     *
     * @return SupportCollection<int, Patient>
     */
    public function listOwnedForPicker(int $therapistUserId, int $limit = 150): SupportCollection;

    /**
     * Owned patient ids whose user full name (first + middle + last) equals
     * `$fullName` after trim, compared case-insensitively.
     *
     * @return list<int>
     */
    public function listOwnedPatientIdsByExactFullName(int $therapistUserId, string $fullName): array;

    /**
     * Search patients belonging to a specific therapist by full name.
     *
     * Used by the appointment slide-over live search. Scoped to
     * `patients.therapist_id` so a therapist can never surface or
     * book another therapist's patient via the typeahead. Returns a
     * lightweight collection with `user` eager loaded — only id,
     * first_name, last_name are needed to render the dropdown.
     *
     * The match is case-insensitive — the implementation lowercases
     * `$term` before binding so callers do not need to pre-normalize.
     */
    public function searchForTherapist(int $therapistUserId, string $term, int $limit = 10): SupportCollection;

    public function hasClinicalData(int $patientId): bool;

    public function hasActiveInjury(int $patientId): bool;

    public function describeRelationshipClinicalData(int $patientId): RelationshipClinicalDataCounts;

    public function assertUnlinkAllowed(int $patientId): void;

    public function userHasAnyRelationshipClinicalData(int $userId): bool;

    public function userHasActivePatientLinks(int $userId): bool;

    /**
     * Admin-only hard-delete impact summary. Counts everything reachable from
     * this user's account across every therapist relationship, for display in
     * the confirmation modal before a permanent, account-wide delete.
     */
    public function buildHardDeleteSummary(int $userId): PatientHardDeleteSummary;
}
