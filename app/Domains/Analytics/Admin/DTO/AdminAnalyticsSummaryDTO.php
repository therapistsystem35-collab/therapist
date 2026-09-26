<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\DTO;

final readonly class AdminAnalyticsSummaryDTO
{
    public function __construct(
        public int $totalTherapists,
        public int $activeTherapists,
        public int $newTherapists,
        public string $newTherapistsTrend,
        public bool $newTherapistsTrendUp,
        public int $totalPatients,
        public int $newPatients,
        public string $newPatientsTrend,
        public bool $newPatientsTrendUp,
        public int $subscriptionsExpiringSoon,
        public int $storageAtLimit,
        public int $storageNearLimit,
    ) {}

    /**
     * @return array<string, int|string|bool>
     */
    public function toArray(): array
    {
        return [
            'total_therapists' => $this->totalTherapists,
            'active_therapists' => $this->activeTherapists,
            'new_therapists' => $this->newTherapists,
            'new_therapists_trend' => $this->newTherapistsTrend,
            'new_therapists_trend_up' => $this->newTherapistsTrendUp,
            'total_patients' => $this->totalPatients,
            'new_patients' => $this->newPatients,
            'new_patients_trend' => $this->newPatientsTrend,
            'new_patients_trend_up' => $this->newPatientsTrendUp,
            'subscriptions_expiring_soon' => $this->subscriptionsExpiringSoon,
            'storage_at_limit' => $this->storageAtLimit,
            'storage_near_limit' => $this->storageNearLimit,
        ];
    }
}
