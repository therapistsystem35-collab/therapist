<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Support\EncryptedId;
use App\Domains\Patients\Actions\Admin\HardDeletePatientAction;
use App\Domains\Patients\Actions\Patient\UnlinkPatientFromTherapistAction;
use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\DTO\Patient\AdminUpdateGuardianContactData;
use App\Domains\Patients\DTO\Patient\AdminUpdatePatientIdentityData;
use App\Domains\Patients\DTO\Patient\PatientHardDeleteSummary;
use App\Domains\Patients\DTO\Patient\RelationshipClinicalDataCounts;
use App\Domains\Patients\Enums\PatientIdentityEditBasis;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\AdminPatientRepository;
use App\Domains\Patients\Repositories\PatientRelationshipGuardRepository;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Patients\Support\AdminPatientListCacheInvalidator;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\UserPhoneComparableQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AdminPatientService
{
    private const MAX_SEARCH_RESULTS = 20;

    /**
     * Minimum filled identifying fields required before Add Patient search runs.
     * Phone counts only with ≥4 digits; middle name / gender never count.
     */
    private const MIN_FILLED_SEARCH_FIELDS = 1;

    public const STATS_CACHE_KEY = 'admin:patients:stats';

    public const TOTAL_COUNT_CACHE_KEY = 'admin:patients:total_count';

    public function __construct(
        private readonly AdminPatientRepository $repository,
        private readonly PhysioPatientListRepository $physioPatientListRepository,
        private readonly PatientSearchService $patientSearchService,
        private readonly PatientService $patientService,
        private readonly PatientRelationshipGuardRepository $guardRepository,
        private readonly UnlinkPatientFromTherapistAction $unlinkPatientFromTherapistAction,
        private readonly HardDeletePatientAction $hardDeletePatientAction,
        private readonly AuditLogService $auditLogService,
        private readonly PatientIdentityService $patientIdentityService,
        private readonly PatientContactUniquenessService $contactUniquenessService,
        private readonly PatientIdentityAuditService $identityAuditService,
    ) {}

    public function list(
        AdminPatientFilterData $filters,
        int $perPage = 20,
        int $page = 1,
    ): LengthAwarePaginator {
        return $this->repository->listWithFilters($filters, $perPage, $page);
    }

    public function count(AdminPatientFilterData $filters): int
    {
        $isUnfiltered = blank($filters->search)
            && blank($filters->therapistSearch)
            && blank($filters->caseStatusFilter)
            && blank($filters->accountStatusFilter);

        if ($isUnfiltered) {
            return (int) cache()->remember(
                self::TOTAL_COUNT_CACHE_KEY,
                60,
                fn (): int => $this->repository->countAllWithFilters($filters),
            );
        }

        return $this->repository->countAllWithFilters($filters);
    }

    /**
     * @return array{
     *     total: int,
     *     active: int,
     *     disabled: int,
     *     open: int,
     *     closed: int
     * }
     */
    public function stats(): array
    {
        return cache()->remember(self::STATS_CACHE_KEY, 60, function (): array {
            return $this->repository->countByStatus();
        });
    }

    public function find(int $patientId): User
    {
        $user = $this->repository->findWithIdentity($patientId);

        if ($user === null) {
            throw (new ModelNotFoundException)->setModel(User::class, [$patientId]);
        }

        return $user;
    }

    public function setActiveStatus(int $patientId, bool $active): void
    {
        $patient = Patient::withoutGlobalScopes()->findOrFail($patientId);
        $therapistUserId = (int) $patient->therapist_id;

        if ($therapistUserId <= 0) {
            throw new RuntimeException('Patient has no owning therapist.');
        }

        if ($active) {
            $this->patientService->reactivatePatient($patientId, $therapistUserId);
        } else {
            $this->patientService->deactivatePatient($patientId, $therapistUserId);
        }

        $this->forgetAdminPatientListCaches();
    }

    public function unlinkPatientRelationship(int $patientId, int $adminUserId): void
    {
        $this->unlinkPatientFromTherapistAction->execute($patientId, $adminUserId, asAdmin: true);

        $this->forgetAdminPatientListCaches();
    }

    public function hardDeletePatient(int $patientId, int $adminUserId): void
    {
        $this->hardDeletePatientAction->execute($patientId, $adminUserId);

        $this->forgetAdminPatientListCaches();
    }

    public function describeHardDeleteImpact(int $patientId): PatientHardDeleteSummary
    {
        $patient = Patient::withoutGlobalScopes()->findOrFail($patientId);

        return $this->guardRepository->buildHardDeleteSummary((int) $patient->user_id);
    }

    public function describeRelationshipClinicalData(int $patientId): RelationshipClinicalDataCounts
    {
        return $this->guardRepository->describeRelationshipClinicalData($patientId);
    }

    /**
     * Admin may change any identity/contact field; a blank input clears it.
     * Uniqueness and audit are the same as the shared identity path.
     */
    public function updateIdentity(int $userId, AdminUpdatePatientIdentityData $data, ?int $patientRecordId = null): void
    {
        $user = User::query()->findOrFail($userId);

        $email = $data->email !== null ? trim($data->email) : null;
        $phone = $data->phone !== null ? trim($data->phone) : null;
        $gender = $data->gender !== null && trim($data->gender) !== ''
            ? strtolower(trim($data->gender))
            : null;

        $changedFields = $this->patientIdentityService->changedFields($user, [
            'first_name' => $data->firstName,
            'last_name' => $data->lastName,
            'middle_name' => $data->middleName,
            'date_of_birth' => $data->dateOfBirth !== null && trim($data->dateOfBirth) !== '' ? $data->dateOfBirth : null,
            'gender' => $gender,
            'email' => $email !== '' ? $email : null,
            'phone' => $phone !== '' ? $phone : null,
            'nationality' => $data->nationality !== null && trim($data->nationality) !== '' ? trim($data->nationality) : null,
            'blood_type' => $data->bloodType !== null && trim($data->bloodType) !== '' ? trim($data->bloodType) : null,
            'address' => $data->address !== null && trim($data->address) !== '' ? trim($data->address) : null,
        ]);

        if ($changedFields === []) {
            return;
        }

        $this->contactUniquenessService->assertAvailable(
            $userId,
            $changedFields['phone']['new'] ?? null,
            $changedFields['email']['new'] ?? null,
        );

        DB::transaction(function () use ($user, $userId, $changedFields): void {
            $this->contactUniquenessService->guardWrite(fn () => $this->repository->updateUserIdentity(
                $userId,
                array_map(static fn (array $values): mixed => $values['new'], $changedFields),
            ));

            $this->identityAuditService->logFieldChanges(
                $user,
                array_fill_keys(array_keys($changedFields), PatientIdentityEditBasis::Admin),
                auth()->id() !== null ? (int) auth()->id() : null,
                UserRole::Admin->value,
            );
        });
    }

    /**
     * @return array{guardian: User, phone_changed: bool}
     */
    public function updateGuardianContact(
        AdminUpdateGuardianContactData $data,
        int $patientId,
        int $actorUserId,
    ): array {
        $result = $this->repository->updateGuardianContact($patientId, [
            'guardian_patient_id' => $data->guardianPatientId,
            'first_name' => $data->firstName,
            'last_name' => $data->lastName,
            'phone' => $data->phone,
            'relationship' => $data->relationship,
        ]);

        if ($result['phone_changed']) {
            $patient = Patient::query()->findOrFail($patientId);
            $this->auditLogService->log(
                AuditAction::PatientGuardianPhoneUpdated,
                $patient,
                $actorUserId,
                [],
                ['guardian_user_id' => (int) $result['guardian']->id],
            );
        }

        return $result;
    }

    public function hasSufficientSearchCriteria(array $criteria): bool
    {
        return $this->countFilledSearchFields($criteria) >= self::MIN_FILLED_SEARCH_FIELDS;
    }

    public function insufficientSearchCriteriaMessage(): string
    {
        return 'Fill in at least 1 field (phone, name, date of birth, or email) to search.';
    }

    /**
     * Count identifying fields that contribute to the Add Patient search gate.
     *
     * @param  array{
     *     phone?: string,
     *     firstName?: string,
     *     lastName?: string,
     *     dob?: string,
     *     email?: string,
     * }  $criteria
     */
    public function countFilledSearchFields(array $criteria): int
    {
        $phone = (string) ($criteria['phone'] ?? '');
        $phoneCounts = $phone !== ''
            && strlen((string) preg_replace('/\D+/', '', $phone)) >= 4;

        return collect([
            'phone' => $phoneCounts,
            'firstName' => ! blank($criteria['firstName'] ?? null),
            'lastName' => ! blank($criteria['lastName'] ?? null),
            'dob' => ! blank($criteria['dob'] ?? null),
            'email' => ! blank($criteria['email'] ?? null),
        ])->filter()->count();
    }

    public function searchUsersForCreate(array $criteria): array
    {
        $searchPhone = $this->normalizePhone((string) ($criteria['phone'] ?? ''));
        $searchFirst = trim(mb_strtolower((string) ($criteria['firstName'] ?? '')));
        $searchLast = trim(mb_strtolower((string) ($criteria['lastName'] ?? '')));
        $searchDob = trim((string) ($criteria['dob'] ?? ''));
        $searchEmail = trim(mb_strtolower((string) ($criteria['email'] ?? '')));

        $hasPhone = strlen($searchPhone) >= 4;
        $hasName = $searchFirst !== '' && $searchLast !== '';

        if ($this->isPhoneOnlySearch($hasPhone, $hasName, $searchFirst, $searchLast, $searchDob, $searchEmail)) {
            return $this->searchUsersByPhoneOnly($searchPhone, $criteria);
        }

        $matches = $this->physioPatientListRepository->searchDirectoryUsers(
            $searchPhone,
            $searchFirst,
            $searchLast,
            $searchDob,
            $searchEmail,
            $hasPhone,
            $hasName,
            self::MAX_SEARCH_RESULTS + 1,
        );

        $matches = $matches->sortByDesc(function (User $user) use (
            $searchPhone,
            $searchFirst,
            $searchLast,
            $searchDob,
            $searchEmail,
            $hasPhone,
            $hasName,
        ): int {
            return $this->userScore(
                $user,
                $searchPhone,
                $searchFirst,
                $searchLast,
                $searchDob,
                $searchEmail,
                $hasPhone,
                $hasName,
            );
        })->values();

        $totalFound = $matches->count();

        if ($totalFound === 0) {
            if ($hasPhone) {
                $phoneMatch = $this->patientSearchService->userByNormalizedPhone((string) ($criteria['phone'] ?? ''));

                if ($phoneMatch !== null) {
                    return [
                        'state' => 'results',
                        'results' => [$this->buildSearchResult($phoneMatch)],
                    ];
                }
            }

            return [
                'state' => 'notfound',
                'results' => [],
            ];
        }

        return [
            'state' => 'results',
            'results' => $matches
                ->take(self::MAX_SEARCH_RESULTS)
                ->map(fn (User $user): array => $this->buildSearchResult($user))
                ->all(),
        ];
    }

    private function userScore(
        User $user,
        string $searchPhone,
        string $searchFirst,
        string $searchLast,
        string $searchDob,
        string $searchEmail,
        bool $hasPhone,
        bool $hasName,
    ): int {
        $score = 0;

        if ($hasPhone) {
            $stored = $this->storedPhoneComparable($user);

            if ($stored !== '' && $stored === $searchPhone) {
                $score += 3;
            } elseif ($stored !== ''
                && (str_contains($stored, $searchPhone) || str_contains($searchPhone, $stored))
            ) {
                $score += 2;
            }
        }

        if ($hasName) {
            $firstOk = str_contains(mb_strtolower((string) ($user->first_name ?? '')), $searchFirst);
            $lastOk = str_contains(mb_strtolower((string) ($user->last_name ?? '')), $searchLast);

            if ($firstOk && $lastOk) {
                $score += 2;
            } elseif ($firstOk || $lastOk) {
                $score += 1;
            }
        }

        if ($searchDob !== '' && $user->date_of_birth !== null) {
            if ($user->date_of_birth->format('Y-m-d') === $searchDob) {
                $score += 2;
            }
        }

        if ($searchEmail !== '' && $user->email !== null && $user->email !== '') {
            $email = mb_strtolower((string) $user->email);

            if ($email === $searchEmail) {
                $score += 2;
            } elseif (str_contains($email, $searchEmail)) {
                $score += 1;
            }
        }

        return $score;
    }

    /**
     * @param  array<string, mixed>  $criteria
     * @return array{state: string, results: array<int, array<string, mixed>>}
     */
    private function searchUsersByPhoneOnly(string $searchPhone, array $criteria): array
    {
        $baseQuery = $this->physioPatientListRepository->directoryCandidateQuery();
        $query = (clone $baseQuery)->select([
            'id',
            'first_name',
            'middle_name',
            'last_name',
            'phone',
            'phone_normalized',
            'email',
            'date_of_birth',
            'gender',
            'role',
        ]);
        UserPhoneComparableQuery::applyPartialComparableMatch($query, $searchPhone);

        $matches = $query->limit(self::MAX_SEARCH_RESULTS + 1)->get();

        if ($matches->isEmpty()) {
            // Temporary migration-to-backfill fallback; remove after production is fully backfilled.
            $matches = UserPhoneComparableQuery::nullPartialComparableMatches($baseQuery, $searchPhone)
                ->take(self::MAX_SEARCH_RESULTS + 1)
                ->values();
        }

        $matches = $matches->sortByDesc(
            fn (User $user): int => $this->userScore(
                $user,
                $searchPhone,
                '',
                '',
                '',
                '',
                true,
                false,
            ),
        )->values();

        $totalFound = $matches->count();

        if ($totalFound === 0) {
            $phoneMatch = $this->patientSearchService->userByNormalizedPhone((string) ($criteria['phone'] ?? ''));

            if ($phoneMatch !== null) {
                return [
                    'state' => 'results',
                    'results' => [$this->buildSearchResult($phoneMatch)],
                ];
            }

            return [
                'state' => 'notfound',
                'results' => [],
            ];
        }

        return [
            'state' => 'results',
            'results' => $matches
                ->take(self::MAX_SEARCH_RESULTS)
                ->map(fn (User $user): array => $this->buildSearchResult($user))
                ->all(),
        ];
    }

    private function isPhoneOnlySearch(
        bool $hasPhone,
        bool $hasName,
        string $searchFirst,
        string $searchLast,
        string $searchDob,
        string $searchEmail,
    ): bool {
        return $hasPhone
            && ! $hasName
            && $searchFirst === ''
            && $searchLast === ''
            && $searchDob === ''
            && $searchEmail === '';
    }

    private function storedPhoneComparable(User $user): string
    {
        $normalized = $user->phone_normalized;

        if ($normalized !== null && $normalized !== '') {
            return (string) $normalized;
        }

        return $this->normalizePhone((string) ($user->phone ?? ''));
    }

    private function buildSearchResult(User $user): array
    {
        $firstName = (string) ($user->first_name ?? '');
        $middleName = (string) ($user->middle_name ?? '');
        $lastName = (string) ($user->last_name ?? '');

        $fullName = trim(implode(' ', array_filter([
            $firstName !== '' ? $firstName : null,
            $middleName !== '' ? $middleName : null,
            $lastName !== '' ? $lastName : null,
        ])));

        $firstInitial = $firstName !== '' ? mb_substr($firstName, 0, 1) : 'P';
        $lastInitial = $lastName !== '' ? mb_substr($lastName, 0, 1) : 'T';

        $rawEmail = $user->email !== null ? (string) $user->email : '';
        $email = ($rawEmail !== '' && ! str_ends_with($rawEmail, '@patients.internal'))
            ? $rawEmail
            : null;

        return [
            'user_id' => (int) $user->id,
            'encrypted_user_id' => EncryptedId::encode((int) $user->id),
            'full_name' => $fullName,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'initials' => mb_strtoupper($firstInitial.$lastInitial),
            'phone' => $user->phone !== null && $user->phone !== '' ? (string) $user->phone : null,
            'email' => $email,
            'dob' => $user->date_of_birth?->format('M d, Y'),
            'dob_raw' => $user->date_of_birth?->format('Y-m-d'),
            'gender' => $user->gender,
            'middle_name' => $user->middle_name,
        ];
    }

    public function listGuardianLinks(int $patientId): Collection
    {
        return $this->repository->listGuardianLinks($patientId);
    }

    private function normalizePhone(string $phone): string
    {
        return app(PhoneE164Normalizer::class)->comparable($phone);
    }

    private function forgetAdminPatientListCaches(): void
    {
        AdminPatientListCacheInvalidator::forget();
    }
}
