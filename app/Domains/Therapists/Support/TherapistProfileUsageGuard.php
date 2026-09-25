<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Support;

use App\Domains\Patients\Exceptions\PatientLimitExceededException;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use DomainException;

final class TherapistProfileUsageGuard
{
    public const string AUDIENCE_THERAPIST = 'therapist';

    public const string AUDIENCE_ADMIN = 'admin';

    public function __construct(
        private readonly ITherapistRepository $therapistRepository,
        private readonly IPatientRepository $patientRepository,
    ) {}

    public function assertCanAddPatient(
        int $therapistUserId,
        string $audience = self::AUDIENCE_THERAPIST,
    ): void {
        $profile = $this->therapistRepository->findByUserId($therapistUserId);

        if ($profile === null) {
            throw new DomainException('Therapist profile could not be resolved.');
        }

        $maxPatients = $profile->max_patients !== null ? (int) $profile->max_patients : null;

        if (TherapistUsageFormatter::isUnlimited($maxPatients)) {
            return;
        }

        if ($maxPatients === null) {
            return;
        }

        $currentPatients = $this->patientRepository->countForTherapist($therapistUserId);

        if ($currentPatients >= $maxPatients) {
            throw new PatientLimitExceededException(match ($audience) {
                self::AUDIENCE_ADMIN => sprintf(
                    'This therapist has reached their patient limit (%d). Increase their limit before adding more patients.',
                    $maxPatients,
                ),
                default => sprintf(
                    'You have reached your patient limit (%d). Upgrade your plan or contact support to add more patients.',
                    $maxPatients,
                ),
            });
        }
    }
}
