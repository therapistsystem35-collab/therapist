<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\UserPhoneComparableQuery;
use Illuminate\Support\Collection;

/**
 * Owns the "Add Patient" search workflow for the physio panel.
 *
 * This service is the single source of truth for the modal's
 * candidate-set, score, cap, and result-payload rules. Moving it out
 * of the Filament page removes ~240 lines of business logic from the
 * presentation layer and keeps the page reduced to: validate inputs
 * → call this service → assign results to component state.
 *
 * The implementation deliberately matches the previous in-page
 * behaviour byte-for-byte so the existing feature-test coverage
 * (PatientsListPageTest) continues to pin every rule.
 */
class PatientSearchService
{
    /**
     * Hard cap on the result list. > MAX_RESULTS matches collapse to
     * the 'toomany' branch instead of being truncated silently — see
     * the searchPatient docblock on PatientsList for the reasoning.
     */
    private const MAX_RESULTS = 20;

    /**
     * Minimum digit count for a phone fragment to count toward the
     * search. Anything below this would match almost every stored
     * number and would dilute the score sort.
     */
    private const MIN_PHONE_DIGITS = 4;

    public function __construct(
        private readonly PhysioPatientListRepository $patientRepository,
        private readonly PhoneE164Normalizer $phoneNormalizer,
    ) {}

    public function search(array $criteria, int $therapistUserId): array
    {
        $searchPhone = $this->normalizePhone((string) ($criteria['phone'] ?? ''));
        $searchFirst = trim(mb_strtolower((string) ($criteria['firstName'] ?? '')));
        $searchLast = trim(mb_strtolower((string) ($criteria['lastName'] ?? '')));
        $searchDob = trim((string) ($criteria['dob'] ?? ''));
        $searchEmail = trim(mb_strtolower((string) ($criteria['email'] ?? '')));

        // Search-pass gates — distinct from the field-count guard that
        // the page applies up-front. $hasPhone needs ≥ 4 digits to
        // avoid matching every stored number on a 3-digit fragment;
        // $hasName needs BOTH first and last set because the name
        // match rule is first-AND-last, while single-token name input
        // falls through to a separate first-OR-last partial branch.
        $hasPhone = strlen($searchPhone) >= self::MIN_PHONE_DIGITS;
        $hasName = $searchFirst !== '' && $searchLast !== '';

        if ($this->isPhoneOnlySearch($hasPhone, $hasName, $searchFirst, $searchLast, $searchDob, $searchEmail)) {
            return $this->searchPhoneOnly($searchPhone, $therapistUserId);
        }

        $matches = $this->patientRepository->searchDirectoryUsers(
            $searchPhone,
            $searchFirst,
            $searchLast,
            $searchDob,
            $searchEmail,
            $hasPhone,
            $hasName,
            self::MAX_RESULTS + 1,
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
            return $this->score(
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

        if ($totalFound > self::MAX_RESULTS) {
            return [
                'state' => 'toomany',
                'results' => [],
                'too_many' => true,
            ];
        }

        if ($totalFound === 0) {
            // Last-line fallback BEFORE flipping to 'notfound'.
            //
            // SQL directory search can still miss a phone duplicate when
            // phone_normalized is null (pre-backfill rows) or when the
            // account sits outside the patient-role / patients-row scope
            // the directory query uses. Exact normalised phone lookup
            // covers that edge; returned as a single-card payload so the
            // therapist can link or recognise the duplicate.
            if ($hasPhone) {
                $phoneMatch = $this->userByNormalizedPhone($searchPhone);

                if ($phoneMatch !== null) {
                    $patientRows = $this->patientRepository->patientsForTherapistByUserIds(
                        $therapistUserId,
                        [(int) $phoneMatch->id],
                    );

                    return [
                        'state' => 'results',
                        'results' => [$this->buildResultPayload(
                            $phoneMatch,
                            $patientRows->get((int) $phoneMatch->id),
                        )],
                        'too_many' => false,
                    ];
                }
            }

            return [
                'state' => 'notfound',
                'results' => [],
                'too_many' => false,
            ];
        }

        return [
            'state' => 'results',
            'results' => $this->mapResults($matches, $therapistUserId),
            'too_many' => false,
        ];
    }

    public function userByNormalizedPhone(string $phone): ?User
    {
        $normalised = $this->phoneNormalizer->comparable($phone);

        if ($normalised === '' || strlen($normalised) < self::MIN_PHONE_DIGITS) {
            return null;
        }

        $user = User::query()
            ->where('phone_normalized', $normalised)
            ->first();

        if ($user !== null) {
            return $user;
        }

        // Temporary migration-to-backfill fallback; remove after production is fully backfilled.
        return UserPhoneComparableQuery::firstNullComparableMatch(User::query(), $normalised);
    }

    public function findUserById(int $userId): ?User
    {
        if ($userId <= 0) {
            return null;
        }

        return User::query()->find($userId);
    }

    private function score(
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
     * Reduce a phone string to digits only. Used on BOTH sides of the
     * search comparison so any formatting (spaces, dashes, leading 00,
     * country-code "+") never blocks a legitimate match.
     */
    public function normalizePhone(string $phone): string
    {
        return $this->phoneNormalizer->comparable($phone);
    }

    private function storedPhoneComparable(User $user): string
    {
        $normalized = $user->phone_normalized;

        if ($normalized !== null && $normalized !== '') {
            return (string) $normalized;
        }

        return $this->normalizePhone((string) ($user->phone ?? ''));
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

    /**
     * @return array{state: string, results: array<int, array<string, mixed>>, too_many: bool}
     */
    private function searchPhoneOnly(string $searchPhone, int $therapistUserId): array
    {
        $baseQuery = $this->patientRepository->directoryCandidateQuery();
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

        $matches = $query->limit(self::MAX_RESULTS + 1)->get();

        if ($matches->isEmpty()) {
            // Temporary migration-to-backfill fallback; remove after production is fully backfilled.
            $matches = UserPhoneComparableQuery::nullPartialComparableMatches($baseQuery, $searchPhone)
                ->take(self::MAX_RESULTS + 1)
                ->values();
        }

        $matches = $matches->sortByDesc(
            fn (User $user): int => $this->score(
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

        if ($totalFound > self::MAX_RESULTS) {
            return [
                'state' => 'toomany',
                'results' => [],
                'too_many' => true,
            ];
        }

        if ($totalFound === 0) {
            $phoneMatch = $this->userByNormalizedPhone($searchPhone);

            if ($phoneMatch !== null) {
                $patientRows = $this->patientRepository->patientsForTherapistByUserIds(
                    $therapistUserId,
                    [(int) $phoneMatch->id],
                );

                return [
                    'state' => 'results',
                    'results' => [$this->buildResultPayload(
                        $phoneMatch,
                        $patientRows->get((int) $phoneMatch->id),
                    )],
                    'too_many' => false,
                ];
            }

            return [
                'state' => 'notfound',
                'results' => [],
                'too_many' => false,
            ];
        }

        return [
            'state' => 'results',
            'results' => $this->mapResults($matches, $therapistUserId),
            'too_many' => false,
        ];
    }

    /**
     * @param  Collection<int, User>  $matches
     * @return list<array<string, mixed>>
     */
    private function mapResults(Collection $matches, int $therapistUserId): array
    {
        $patientRows = $this->patientRepository->patientsForTherapistByUserIds(
            $therapistUserId,
            $matches->map(fn (User $user): int => (int) $user->id)->all(),
        );

        return $matches
            ->map(function (User $user) use ($patientRows): array {
                return $this->buildResultPayload(
                    $user,
                    $patientRows->get((int) $user->id),
                );
            })
            ->all();
    }

    /**
     * @return array{
     *     encrypted_user_id: string,
     *     full_name: string,
     *     initials: string,
     *     phone: ?string,
     *     phone_display: ?string,
     *     email: ?string,
     *     dob: ?string,
     *     already_mine: bool,
     *     profile_url: ?string,
     * }
     */
    private function buildResultPayload(User $user, ?Patient $patientRow): array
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

        $alreadyMine = $patientRow !== null;

        $profileUrl = $alreadyMine
            ? '/physio-dashboard/patients/profile?patient_id='.EncryptedId::encode((int) $patientRow->id)
            : null;

        $phone = $user->phone !== null && $user->phone !== '' ? (string) $user->phone : null;

        return [
            'encrypted_user_id' => EncryptedId::encode((int) $user->id),
            'full_name' => $fullName,
            'initials' => mb_strtoupper($firstInitial.$lastInitial),
            'phone' => $phone,
            'phone_display' => $phone !== null
                ? app(PhoneDisplayFormatter::class)->format($phone)
                : null,
            'email' => $email,
            'dob' => $user->date_of_birth?->format('M d, Y'),
            'already_mine' => $alreadyMine,
            'profile_url' => $profileUrl,
        ];
    }
}
