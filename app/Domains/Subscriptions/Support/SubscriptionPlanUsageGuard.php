<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Storage\Interface\Repositories\IFileUsageRepository;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Interface\Repositories\IQuotaLimitRepository;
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
        private readonly IQuotaLimitRepository $quotaLimitRepository,
    ) {}

    public function assertFitsCurrentUsage(
        SubscriptionPlan $plan,
        int $therapistUserId,
        string $audience = self::AUDIENCE_THERAPIST,
    ): void {
        $planMaxPatients = (int) $plan->max_patients;

        if (! TherapistUsageFormatter::isUnlimited($planMaxPatients)) {
            $extraPatients = $this->quotaLimitRepository->sumNumberForTherapist(
                $therapistUserId,
                QuotaLimitType::Patients,
            );
            $effectiveMaxPatients = $planMaxPatients + $extraPatients;
            $currentPatients = $this->patientRepository->countForTherapist($therapistUserId);

            if ($currentPatients > $effectiveMaxPatients) {
                throw new DomainException($this->patientLimitMessage(
                    $audience,
                    $planMaxPatients,
                    $extraPatients,
                    $effectiveMaxPatients,
                    $currentPatients,
                ));
            }
        }

        $planMaxStorageMb = (int) $plan->max_storage_mb;

        if (! TherapistUsageFormatter::isUnlimited($planMaxStorageMb)) {
            $extraStorageMb = $this->quotaLimitRepository->sumNumberForTherapist(
                $therapistUserId,
                QuotaLimitType::Storage,
            );
            $effectiveMaxStorageMb = $planMaxStorageMb + $extraStorageMb;
            $usedBytes = $this->fileUsageRepository->sumBytesForTherapist($therapistUserId);
            $effectiveBytes = $effectiveMaxStorageMb * self::BYTES_PER_MB;

            if ($usedBytes > $effectiveBytes) {
                $usedMb = (int) ceil($usedBytes / self::BYTES_PER_MB);

                throw new DomainException($this->storageLimitMessage(
                    $audience,
                    $planMaxStorageMb,
                    $extraStorageMb,
                    $effectiveMaxStorageMb,
                    $usedMb,
                ));
            }
        }
    }

    /**
     * @return array{max_patients: int, max_storage: int}
     */
    public function profileLimitsFromPlan(SubscriptionPlan $plan, int $therapistUserId): array
    {
        $maxPatients = (int) $plan->max_patients;
        $maxStorageMb = (int) $plan->max_storage_mb;

        if (TherapistUsageFormatter::isUnlimited($maxPatients)) {
            $resolvedPatients = -1;
        } else {
            $resolvedPatients = $maxPatients + $this->quotaLimitRepository->sumNumberForTherapist(
                $therapistUserId,
                QuotaLimitType::Patients,
            );
        }

        if (TherapistUsageFormatter::isUnlimited($maxStorageMb)) {
            $resolvedStorage = -1;
        } else {
            $resolvedStorage = $maxStorageMb + $this->quotaLimitRepository->sumNumberForTherapist(
                $therapistUserId,
                QuotaLimitType::Storage,
            );
        }

        return [
            'max_patients' => $resolvedPatients,
            'max_storage' => $resolvedStorage,
        ];
    }

    private function patientLimitMessage(
        string $audience,
        int $planMaxPatients,
        int $extraPatients,
        int $effectiveMaxPatients,
        int $currentPatients,
    ): string {
        $allowance = $extraPatients > 0
            ? sprintf(
                'up to %d patients (+%d extra = %d)',
                $planMaxPatients,
                $extraPatients,
                $effectiveMaxPatients,
            )
            : sprintf('up to %d patients', $planMaxPatients);

        return match ($audience) {
            self::AUDIENCE_ADMIN => sprintf(
                'This plan allows %s, but the therapist already has %d. Choose a plan with a higher patient limit or keep the existing extras.',
                $allowance,
                $currentPatients,
            ),
            default => sprintf(
                'This plan allows %s, but you already have %d. Choose a plan with a higher patient limit.',
                $allowance,
                $currentPatients,
            ),
        };
    }

    private function storageLimitMessage(
        string $audience,
        int $planMaxStorageMb,
        int $extraStorageMb,
        int $effectiveMaxStorageMb,
        int $usedMb,
    ): string {
        $allowance = $extraStorageMb > 0
            ? sprintf(
                '%d MB of storage (+%d MB extra = %d MB)',
                $planMaxStorageMb,
                $extraStorageMb,
                $effectiveMaxStorageMb,
            )
            : sprintf('%d MB of storage', $planMaxStorageMb);

        return match ($audience) {
            self::AUDIENCE_ADMIN => sprintf(
                'This plan allows %s, but the therapist already uses %d MB. Choose a plan with more storage or keep the existing extras.',
                $allowance,
                $usedMb,
            ),
            default => sprintf(
                'This plan allows %s, but you already use %d MB. Choose a plan with more storage.',
                $allowance,
                $usedMb,
            ),
        };
    }
}
