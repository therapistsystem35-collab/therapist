<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Services;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Core\Analytics\Support\AnalyticsBuckets;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminSessionAnalyticsRepository;
use App\Domains\Analytics\Admin\Support\AdminAnalyticsDefinitions as Rules;

/** Sessions over time (stacked) and the weekday-by-hour heatmap. */
final class AdminSessionAnalyticsService
{
    public const int HEATMAP_FIRST_HOUR = 7;

    public const int HEATMAP_LAST_HOUR = 22;

    private const array DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    public function __construct(
        private readonly IAdminSessionAnalyticsRepository $sessions,
    ) {}

    /** @return array{view: array<string, mixed>, export: list<array<string, mixed>>} */
    public function overview(AnalyticsPeriod $period): array
    {
        $filled = AnalyticsBuckets::fill($period, $this->sessions->sessionSeries($period), ['confirmed', 'auto', 'missed', 'cancelled']);
        $series = [
            'labels' => $filled['labels'],
            'partial' => $filled['partial'],
            'confirmed' => $filled['series']['confirmed'],
            'auto' => $filled['series']['auto'],
            'missed' => $filled['series']['missed'],
            'cancelled' => $filled['series']['cancelled'],
            'marker' => $this->marker($period, $filled['keys']),
            'empty' => $filled['labels'] === [] || array_sum($filled['series']['confirmed']) + array_sum($filled['series']['auto']) + array_sum($filled['series']['missed']) + array_sum($filled['series']['cancelled']) === 0,
        ];

        $rows = [];

        foreach ($series['labels'] as $index => $label) {
            $rows[] = [$label, $series['confirmed'][$index], $series['auto'][$index], $series['missed'][$index], $series['cancelled'][$index]];
        }

        return [
            'view' => ['series' => $series],
            'export' => [
                ['title' => 'Sessions', 'header' => ['Bucket', 'Therapist-confirmed', 'Auto-completed', 'Missed', 'Cancelled'], 'rows' => $rows],
            ],
        ];
    }

    /**
     * Sessions by weekday and hour: its own section so it can be cached longer than the series.
     *
     * @return array{view: array<string, mixed>, export: list<array<string, mixed>>}
     */
    public function heatmapSection(AnalyticsPeriod $period): array
    {
        $heatmap = $this->heatmap($period);
        $heatRows = [];

        foreach ($heatmap['rows'] as $row) {
            $heatRows[] = [$row['day'], ...array_map(static fn (array $cell): int => $cell['value'], $row['cells']), $row['other']['value']];
        }

        return [
            'view' => ['heatmap' => $heatmap],
            'export' => [
                ['title' => 'When sessions happen', 'header' => ['Day', ...array_map(static fn (int $hour): string => sprintf('%02d:00', $hour), $heatmap['hours']), 'Other'], 'rows' => $heatRows],
            ],
        ];
    }

    /**
     * @param  list<string>  $keys
     * @return array{index: int, label: string}|null
     */
    private function marker(AnalyticsPeriod $period, array $keys): ?array
    {
        $date = Rules::STATUS_HISTORY_STARTS;

        if ($date < $period->dateFrom() || $date >= $period->effectiveDateTo()) {
            return null;
        }

        $key = $period->bucketKeyForDate($date);
        $index = $key !== null ? array_search($key, $keys, true) : false;

        return $index === false ? null : ['index' => $index, 'label' => 'Status history starts'];
    }

    /** @return array<string, mixed> */
    private function heatmap(AnalyticsPeriod $period): array
    {
        $hours = range(self::HEATMAP_FIRST_HOUR, self::HEATMAP_LAST_HOUR);
        $grid = [];
        $other = array_fill_keys(array_keys(self::DAYS), 0);

        foreach (array_keys(self::DAYS) as $dow) {
            $grid[$dow] = array_fill_keys($hours, 0);
        }

        foreach ($this->sessions->heatmapCells($period) as $cell) {
            if (isset($grid[$cell['dow']][$cell['hour']])) {
                $grid[$cell['dow']][$cell['hour']] += $cell['total'];
            } elseif (isset($other[$cell['dow']])) {
                $other[$cell['dow']] += $cell['total'];
            }
        }

        $max = 0;
        $total = 0;
        $busiest = null;

        foreach ($grid as $dow => $cells) {
            foreach ($cells as $hour => $value) {
                $total += $value;

                if ($value > $max) {
                    $max = $value;
                    $busiest = ['day' => self::DAYS[$dow], 'hour' => $hour, 'value' => $value];
                }
            }
        }

        $otherMax = max($other);
        $total += array_sum($other);
        $max = max($max, $otherMax);

        $rows = [];

        foreach (self::DAYS as $dow => $day) {
            $rows[] = [
                'day' => $day,
                'cells' => array_map(fn (int $hour): array => [
                    'hour' => $hour,
                    'value' => $grid[$dow][$hour],
                    'level' => $this->level($grid[$dow][$hour], $max),
                ], $hours),
                'other' => ['value' => $other[$dow], 'level' => $this->level($other[$dow], $max)],
            ];
        }

        return [
            'rows' => $rows,
            'hours' => $hours,
            'max' => $max,
            'total' => $total,
            'busiest' => $busiest !== null
                ? sprintf('Busiest: %s at %02d:00 with %s sessions.', $busiest['day'], $busiest['hour'], number_format($busiest['value']))
                : null,
            'empty' => $total === 0,
        ];
    }

    /** 0 for empty, otherwise 1..5 on a linear scale of the busiest cell. */
    private function level(int $value, int $max): int
    {
        if ($value <= 0 || $max <= 0) {
            return 0;
        }

        return max(1, (int) ceil($value / $max * 5));
    }
}
