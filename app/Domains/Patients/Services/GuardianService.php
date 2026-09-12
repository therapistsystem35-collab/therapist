<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Domains\Patients\DTO\GuardianResolutionData;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Interface\Services\IGuardianService;
use App\Domains\Patients\Interface\Services\IPatientSearchService;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Domains\Users\Presenters\UserNamePresenter;
use Illuminate\Support\Str;

class GuardianService implements IGuardianService
{
    public function __construct(
        private readonly IPatientSearchService $patientSearchService,
        private readonly IPatientRepository $patientRepository,
        private readonly PhoneE164Normalizer $phoneNormalizer,
    ) {}

    public function resolveOrCreateGuardian(
        string $firstName,
        string $lastName,
        string $phone,
    ): GuardianResolutionData {
        $existing = $this->patientSearchService->userByNormalizedPhone($phone);

        if ($existing !== null) {
            return new GuardianResolutionData(
                userId: (int) $existing->id,
                wasExisting: true,
                existingFullName: UserNamePresenter::format($existing),
            );
        }

        $trimmedPhone = trim($phone);
        $normalizedPhone = $this->phoneNormalizer->format($trimmedPhone) ?? $trimmedPhone;

        $guardianUser = $this->patientRepository->createPatientUser([
            'first_name' => trim($firstName),
            'middle_name' => null,
            'last_name' => trim($lastName),
            'email' => null,
            'phone' => $normalizedPhone,
            'date_of_birth' => null,
            'gender' => null,
            'password' => Str::password(40),
            'role' => UserRole::Patient,
            'is_active' => true,
        ]);

        return new GuardianResolutionData(
            userId: (int) $guardianUser->id,
            wasExisting: false,
            existingFullName: null,
        );
    }

    public function linkGuardianToPatient(
        int $guardianUserId,
        int $patientId,
        string $relationship,
    ): GuardianPatient {
        $existing = GuardianPatient::query()
            ->active()
            ->where('guardian_user_id', $guardianUserId)
            ->where('patient_id', $patientId)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return GuardianPatient::query()->create([
            'guardian_user_id' => $guardianUserId,
            'patient_id' => $patientId,
            'relationship' => $relationship,
        ]);
    }
}
