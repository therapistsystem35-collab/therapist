<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Services;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Core\Analytics\Support\HalfHourPeakHours;

/**
 * Peak hours across all practices: 48 half-hour slots of the practice day (see HalfHourPeakHours),
 * plus the export sheet.
 */
final class AdminPeakHoursAnalyticsService
{
    /**
     * @param  array<int, int>  $minutes  slot => session minutes (slots without sessions may be omitted)
     * @return array{view: array<string, mixed>, export: list<array<string, mixed>>}
     */
    public function section(AnalyticsPeriod $period, array $minutes): array
    {
        $view = HalfHourPeakHours::build($minutes, $period->effectiveLengthInDays());

        return [
            'view' => $view,
            'export' => [
                [
                    'title' => 'Peak hours',
                    'header' => ['Half hour', 'Sessions running at once (average day)', 'Session minutes'],
                    'rows' => array_map(static fn (array $slot): array => [$slot['start'].'-'.$slot['end'], $slot['average'], $slot['minutes']], $view['slots']),
                ],
            ],
        ];
    }
}
