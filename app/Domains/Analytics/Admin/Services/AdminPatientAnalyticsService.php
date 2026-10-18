<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Services;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Core\Analytics\Support\AnalyticsBuckets;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminPatientAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminTherapistAnalyticsRepository;

/** Platform growth: cumulative therapists and patients plus new patients per bucket. */
final class AdminPatientAnalyticsService
{
    public function __construct(
        private readonly IAdminPatientAnalyticsRepository $patients,
        private readonly IAdminTherapistAnalyticsRepository $therapists,
    ) {}

    /** @return array{view: array<string, mixed>, export: list<array<string, mixed>>} */
    public function growth(AnalyticsPeriod $period): array
    {
        $newTherapists = AnalyticsBuckets::fill($period, $this->therapists->newTherapistsSeries($period), ['aggregate']);
        $newPatients = AnalyticsBuckets::fill($period, $this->patients->newAccountsSeries($period), ['aggregate']);

        $cumulativeTherapists = AnalyticsBuckets::cumulative($newTherapists['series']['aggregate'], $this->therapists->therapistBaseline($period));
        $cumulativePatients = AnalyticsBuckets::cumulative($newPatients['series']['aggregate'], $this->patients->accountsBaseline($period));

        $growth = [
            'labels' => $newPatients['labels'],
            'partial' => $newPatients['partial'],
            'cumulative_therapists' => $cumulativeTherapists,
            'cumulative_patients' => $cumulativePatients,
            'new_patients' => $newPatients['series']['aggregate'],
            'new_therapists' => $newTherapists['series']['aggregate'],
            'empty' => $newPatients['labels'] === [],
        ];

        $rows = [];

        foreach ($growth['labels'] as $index => $label) {
            $rows[] = [
                $label,
                $growth['cumulative_therapists'][$index],
                $growth['cumulative_patients'][$index],
                $growth['new_patients'][$index],
            ];
        }

        return [
            'view' => ['growth' => $growth],
            'export' => [[
                'title' => 'Platform growth',
                'header' => ['Bucket', 'Cumulative therapists', 'Cumulative patients', 'New patients'],
                'rows' => $rows,
            ]],
        ];
    }
}
