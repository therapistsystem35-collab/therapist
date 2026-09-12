<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Patients\DTO\Patient\CheckPatientPhoneDuplicateData;
use App\Domains\Patients\DTO\Patient\PatientPhoneDuplicateResult;
use App\Domains\Patients\Enums\PatientPhoneDuplicateAudience;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Interface\Services\IPatientSearchService;
use App\Domains\Users\Support\UserCredentialGuard;

/**
 * Shared Add Patient phone-duplicate gate for Physio and Admin pages.
 *
 * Audience rules intentionally diverge (product behaviour freeze):
 * - Physio: short-circuits when the phone is not reserved; reserved-but-missing
 *   user is a hard block with cache bust.
 * - Admin: only blocks when a normalised phone already maps to a users row;
 *   direct-create uses without-global-scopes link check against the selected therapist.
 */
class CheckPatientPhoneDuplicateAction
{
    public function __construct(
        private readonly IPatientSearchService $patientSearchService,
        private readonly IPatientRepository $patientRepository,
    ) {}

    public function execute(CheckPatientPhoneDuplicateData $data): PatientPhoneDuplicateResult
    {
        if (blank($data->phone)) {
            return PatientPhoneDuplicateResult::allowed();
        }

        return match ($data->audience) {
            PatientPhoneDuplicateAudience::Physio => $this->checkPhysio($data),
            PatientPhoneDuplicateAudience::Admin => $this->checkAdmin($data),
        };
    }

    private function checkPhysio(CheckPatientPhoneDuplicateData $data): PatientPhoneDuplicateResult
    {
        if (! UserCredentialGuard::phoneIsReserved($data->phone)) {
            return PatientPhoneDuplicateResult::allowed();
        }

        $existingUser = $this->patientSearchService->userByNormalizedPhone($data->phone);

        if ($existingUser === null) {
            return PatientPhoneDuplicateResult::blocked(
                message: 'This phone number is already registered.',
                shouldResetSearchState: true,
                shouldForgetPatientUserListCache: true,
            );
        }

        if ($data->forDirectCreate) {
            if ($data->therapistUserId <= 0) {
                return PatientPhoneDuplicateResult::allowed((int) $existingUser->id);
            }

            $alreadyMine = $this->patientRepository->therapistLinkExists(
                userId: (int) $existingUser->id,
                therapistUserId: $data->therapistUserId,
                withoutGlobalScopes: false,
            );

            if (! $alreadyMine) {
                return PatientPhoneDuplicateResult::allowed((int) $existingUser->id);
            }

            return PatientPhoneDuplicateResult::blocked(
                message: 'A patient with this phone number already exists in your list.',
                existingUserId: (int) $existingUser->id,
            );
        }

        return PatientPhoneDuplicateResult::blocked(
            message: 'A patient with this phone number already exists in the system. Please search again and select them from the results.',
            shouldResetSearchState: true,
            shouldForgetPatientUserListCache: true,
            existingUserId: (int) $existingUser->id,
        );
    }

    private function checkAdmin(CheckPatientPhoneDuplicateData $data): PatientPhoneDuplicateResult
    {
        $existingUser = $this->patientSearchService->userByNormalizedPhone($data->phone);

        if ($existingUser === null) {
            return PatientPhoneDuplicateResult::allowed();
        }

        if ($data->forDirectCreate) {
            if ($data->therapistUserId <= 0) {
                return PatientPhoneDuplicateResult::allowed((int) $existingUser->id);
            }

            $alreadyLinked = $this->patientRepository->therapistLinkExists(
                userId: (int) $existingUser->id,
                therapistUserId: $data->therapistUserId,
                withoutGlobalScopes: true,
            );

            if (! $alreadyLinked) {
                return PatientPhoneDuplicateResult::allowed((int) $existingUser->id);
            }

            return PatientPhoneDuplicateResult::blocked(
                message: 'A patient with this phone number is already assigned to the selected therapist.',
                existingUserId: (int) $existingUser->id,
            );
        }

        return PatientPhoneDuplicateResult::blocked(
            message: 'A patient with this phone number already exists. Search again and select them from the results.',
            shouldResetSearchState: true,
            shouldForgetPatientUserListCache: true,
            existingUserId: (int) $existingUser->id,
        );
    }
}
