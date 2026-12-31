<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Patients\Support\PatientSearchCard;
use App\Domains\Patients\Support\PatientSearchCriteria;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\UserPhoneComparableQuery;
use Illuminate\Support\Collection;

/**
 * Owns the "Add Patient" search workflow for the physio panel.
 *
 * This service is the single source of truth for the modal's
 * candidate-set, score, cap, and result-payload rules, so the
 * controller only validates inputs, calls this service, and returns
 * the results.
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

    public function __construct(
        private readonly PhysioPatientListRepository $patientRepository,
        private readonly PhoneE164Normalizer $phoneNormalizer,
    ) {}

    public function search(array $criteria, int $therapistUserId): array
    {
        // Search-pass gates (PatientSearchCriteria::$hasPhone / $hasName) are distinct from the
        // field-count guard that the page applies up-front.
        $search = PatientSearchCriteria::fromInput($criteria, $this->phoneNormalizer);

        if ($search->isPhoneOnly()) {
            return $this->searchPhoneOnly($search, $therapistUserId);
        }

        $matches = $this->patientRepository->searchDirectoryUsers(
            $search->phone,
            $search->firstName,
            $search->lastName,
            $search->dob,
            $search->email,
            $search->hasPhone,
            $search->hasName,
            self::MAX_RESULTS + 1,
        );

        $matches = $matches->sortByDesc(fn (User $user): int => $search->score($user))->values();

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
            if ($search->hasPhone) {
                $phoneMatch = $this->userByNormalizedPhone($search->phone);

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

        if ($normalised === '' || strlen($normalised) < PatientSearchCriteria::MIN_PHONE_DIGITS) {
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

    /**
     * @return array{state: string, results: array<int, array<string, mixed>>, too_many: bool}
     */
    private function searchPhoneOnly(PatientSearchCriteria $search, int $therapistUserId): array
    {
        $matches = $this->patientRepository
            ->phoneOnlyDirectoryMatches($search->phone, self::MAX_RESULTS + 1)
            ->sortByDesc(fn (User $user): int => $search->score($user))
            ->values();

        $totalFound = $matches->count();

        if ($totalFound > self::MAX_RESULTS) {
            return [
                'state' => 'toomany',
                'results' => [],
                'too_many' => true,
            ];
        }

        if ($totalFound === 0) {
            $phoneMatch = $this->userByNormalizedPhone($search->phone);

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
        $identity = PatientSearchCard::identity($user);

        $alreadyMine = $patientRow !== null;

        $profileUrl = $alreadyMine
            ? '/physio-dashboard/patients/profile?patient_id='.EncryptedId::encode((int) $patientRow->id)
            : null;

        $phone = $user->phone !== null && $user->phone !== '' ? (string) $user->phone : null;

        return [
            'encrypted_user_id' => EncryptedId::encode((int) $user->id),
            'full_name' => $identity['full_name'],
            'initials' => $identity['initials'],
            'phone' => $phone,
            'phone_display' => $phone !== null
                ? app(PhoneDisplayFormatter::class)->format($phone)
                : null,
            'email' => $identity['email'],
            'dob' => $user->date_of_birth?->format('M d, Y'),
            'already_mine' => $alreadyMine,
            'profile_url' => $profileUrl,
        ];
    }
}
