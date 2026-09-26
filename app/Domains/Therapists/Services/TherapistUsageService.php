<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Services;

use App\Domains\Patients\Repositories\PatientCaseMetricsRepository;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Storage\Repositories\FileUsageRepository;
use App\Domains\Therapists\Repositories\TherapistRepository;
use App\Domains\Therapists\Support\TherapistUsageFormatter;
use App\Domains\Therapists\Support\TherapistUsageTrendBuilder;
use Illuminate\Support\Carbon;

final class TherapistUsageService
{
    public function __construct(
        private readonly TherapistRepository $therapistRepository,
        private readonly PhysioPatientListRepository $patientRepository,
        private readonly PatientCaseMetricsRepository $metricsRepository,
        private readonly FileUsageRepository $fileUsageRepository,
    ) {}

    public function snapshotForTherapist(int $therapistUserId): array
    {
        $profile = $this->therapistRepository->findByUserId($therapistUserId);

        if ($profile === null) {
            return TherapistUsageFormatter::emptySnapshot();
        }

        $patientCount = $this->patientRepository->countForTherapist($therapistUserId);
        $usedBytes = $this->fileUsageRepository->sumBytesForTherapist($therapistUserId);

        return TherapistUsageFormatter::formatSnapshot(
            patientCount: $patientCount,
            maxPatients: $profile->max_patients !== null ? (int) $profile->max_patients : null,
            usedBytes: $usedBytes,
            maxStorageMb: $profile->max_storage !== null ? (int) $profile->max_storage : null,
        );
    }

    public function trendsForTherapist(int $therapistUserId, int $days = 30): array
    {
        $safeDays = max(1, $days);
        $to = Carbon::today();
        $from = $to->copy()->subDays($safeDays - 1)->startOfDay();

        $patientIndexed = $this->metricsRepository->dailyCreatedSeriesForTherapist(
            $therapistUserId,
            $from,
            $to,
        );

        $storageIndexed = $this->fileUsageRepository->dailyBytesSeriesForTherapist(
            $therapistUserId,
            $from,
            $to,
        );

        $storageIndexedMb = [];

        foreach ($storageIndexed as $date => $bytes) {
            $storageIndexedMb[$date] = round($bytes / (1024 * 1024), 1);
        }

        $patientSeries = TherapistUsageTrendBuilder::fillDailySeries($from, $to, $patientIndexed);
        $storageSeries = TherapistUsageTrendBuilder::fillDailySeries($from, $to, $storageIndexedMb);

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'patients' => [
                'labels' => TherapistUsageTrendBuilder::extractLabels($patientSeries),
                'values' => TherapistUsageTrendBuilder::extractValues($patientSeries),
                'has_data' => TherapistUsageTrendBuilder::seriesHasData($patientSeries),
            ],
            'storage' => [
                'labels' => TherapistUsageTrendBuilder::extractLabels($storageSeries),
                'values' => TherapistUsageTrendBuilder::extractValues($storageSeries),
                'has_data' => TherapistUsageTrendBuilder::seriesHasData($storageSeries),
            ],
        ];
    }
}
