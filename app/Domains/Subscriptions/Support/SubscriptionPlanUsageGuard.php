<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Storage\Interface\Repositories\IFileUsageRepository;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Support\TherapistUsageFormatter;
use DomainException;

final class SubscriptionPlanUsageGuard
{
    public const string AUDIENCE_THERAPIST = 'therapist';

    public const string AUDIENCE_ADMIN = 'admin';

    private const int BYTES_PER_MB = 1024 * 1024;

    public function __construct(
        private readonly IPatientRepository $patientRepository,
        private readonly IFileUsageRepository $fileUsageRepository,
    ) {}

    public function assertFitsCurrentUsage(
        SubscriptionPlan $plan,
        int $therapistUserId,
        string $audience = self::AUDIENCE_THERAPIST,
    ): void {
        $planMaxPatients = (int) $plan->max_patients;

        if (! TherapistUsageFormatter::isUnlimited($planMaxPatients)) {
            $currentPatients = $this->patientRepository->countForTherapist($therapistUserId);

            if ($currentPatients > $planMaxPatients) {
                throw new DomainException(match ($audience) {
                    self::AUDIENCE_ADMIN => sprintf(
                        'This plan allows up to %d patients, but the therapist already has %d. Choose a plan with a higher patient limit.',
                        $planMaxPatients,
                        $currentPatients,
                    ),
                    default => sprintf(
                        'This plan allows up to %d patients, but you already have %d. Choose a plan with a higher patient limit.',
                        $planMaxPatients,
                        $currentPatients,
                    ),
                });
            }
        }

        $planMaxStorageMb = (int) $plan->max_storage_mb;

        if (! TherapistUsageFormatter::isUnlimited($planMaxStorageMb)) {
            $usedBytes = $this->fileUsageRepository->sumBytesForTherapist($therapistUserId);
            $planBytes = $planMaxStorageMb * self::BYTES_PER_MB;

            if ($usedBytes > $planBytes) {
                $usedMb = (int) ceil($usedBytes / self::BYTES_PER_MB);

                throw new DomainException(match ($audience) {
                    self::AUDIENCE_ADMIN => sprintf(
                        'This plan allows %d MB of storage, but the therapist already uses %d MB. Choose a plan with more storage.',
                        $planMaxStorageMb,
                        $usedMb,
                    ),
                    default => sprintf(
                        'This plan allows %d MB of storage, but you already use %d MB. Choose a plan with more storage.',
                        $planMaxStorageMb,
                        $usedMb,
                    ),
                });
            }
        }
    }

    /**
     * @return array{max_patients: int, max_storage: int}
     */
    public static function profileLimitsFromPlan(SubscriptionPlan $plan): array
    {
        $maxPatients = (int) $plan->max_patients;
        $maxStorageMb = (int) $plan->max_storage_mb;

        return [
            'max_patients' => TherapistUsageFormatter::isUnlimited($maxPatients) ? -1 : $maxPatients,
            'max_storage' => TherapistUsageFormatter::isUnlimited($maxStorageMb) ? -1 : $maxStorageMb,
        ];
    }
}
