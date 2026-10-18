<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Services;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminUsageAnalyticsRepository;
use Carbon\CarbonImmutable;

/** "When therapists use TheraLink": weekday-by-hour heatmap plus hour and weekday bars. */
final class AdminUsageAnalyticsService
{
    private const array DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    public function __construct(
        private readonly IAdminUsageAnalyticsRepository $usage,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $roster
     * @return array{view: array<string, mixed>, export: list<array<string, mixed>>}
     */
    public function overview(AnalyticsPeriod $period, array $roster): array
    {
        $single = $period->therapistId !== null;
        $name = $single ? ($roster[0]['name'] ?? 'this therapist') : null;
        $hours = range(0, 23);

        $grid = array_fill_keys(array_keys(self::DAYS), array_fill_keys($hours, 0));
        $byHour = array_fill_keys($hours, 0);

        foreach ($this->usage->hourCells($period) as $cell) {
            $grid[$cell['dow']][$cell['hour']] += $cell['total'];
            $byHour[$cell['hour']] += $cell['total'];
        }

        $weekdays = $this->usage->weekdayActive($period);
        $byDay = [];

        foreach (self::DAYS as $dow => $day) {
            $byDay[$dow] = (int) ($weekdays[$dow] ?? 0);
        }

        $max = max(1, ...array_map('max', $grid));
        $total = array_sum($byHour);
        $started = $this->usage->trackingStartedOn();
        $summary = $this->usage->summary($period);

        $rows = [];

        foreach (self::DAYS as $dow => $day) {
            $rows[] = [
                'day' => $day,
                'cells' => array_map(fn (int $hour): array => [
                    'hour' => $hour,
                    'value' => $grid[$dow][$hour],
                    'level' => $this->level($grid[$dow][$hour], $max),
                ], $hours),
            ];
        }

        $peakHour = $total > 0 ? array_search(max($byHour), $byHour, true) : null;
        $peakDow = array_sum($byDay) > 0 ? array_search(max($byDay), $byDay, true) : null;

        $view = [
            'single' => $single,
            'title' => $single ? "When {$name} uses TheraLink" : 'When therapists use TheraLink',
            'unit' => $single ? 'days active' : 'therapists active',
            'rows' => $rows,
            'hours' => $hours,
            'hour_labels' => array_map(static fn (int $hour): string => sprintf('%02d', $hour), $hours),
            'by_hour' => array_values($byHour),
            'peak_hour' => $peakHour,
            'day_labels' => array_map(static fn (string $day): string => substr($day, 0, 3), array_values(self::DAYS)),
            'by_day' => array_values($byDay),
            'peak_day_index' => $peakDow !== null ? $peakDow - 1 : null,
            'summary' => $this->summaryLine($period, $summary, $peakDow, $peakHour, $started),
            'tracking_started_on' => $started !== null && $started > $period->dateFrom() ? CarbonImmutable::parse($started)->format('M j, Y') : null,
            'empty' => $total === 0,
        ];

        return [
            'view' => $view,
            'export' => [
                ['title' => $view['title'].' (hour by weekday)', 'header' => ['Day', ...$view['hour_labels']], 'rows' => array_map(static fn (array $row): array => [$row['day'], ...array_column($row['cells'], 'value')], $rows)],
                ['title' => 'Therapist activity by hour', 'header' => ['Hour', 'Therapist-hours'], 'rows' => array_map(null, $view['hour_labels'], $view['by_hour'])],
                ['title' => 'Therapist activity by weekday', 'header' => ['Weekday', 'Therapist-days'], 'rows' => array_map(null, array_values(self::DAYS), $view['by_day'])],
            ],
        ];
    }

    /** @param  array{therapists: int, active_days: int}  $summary */
    private function summaryLine(AnalyticsPeriod $period, array $summary, ?int $peakDow, ?int $peakHour, ?string $started): ?string
    {
        if ($peakDow === null || $peakHour === null) {
            return null;
        }

        $from = $started !== null && $started > $period->dateFrom() ? CarbonImmutable::parse($started, 'UTC') : CarbonImmutable::parse($period->dateFrom(), 'UTC');
        $to = CarbonImmutable::parse($period->effectiveDateTo(), 'UTC');
        $weeks = max(1.0, $from->diffInDays($to, true) / 7);
        $average = $summary['therapists'] > 0 ? $summary['active_days'] / $summary['therapists'] / $weeks : 0.0;

        return sprintf(
            'Busiest day: %s. Peak hour: %02d:00 to %02d:00. Average active days per therapist per week: %s.',
            self::DAYS[$peakDow],
            $peakHour,
            ($peakHour + 1) % 24,
            number_format($average, 1),
        );
    }

    /** 0 for empty, otherwise 1..5 on a linear scale of the busiest cell. */
    private function level(int $value, int $max): int
    {
        return $value <= 0 ? 0 : max(1, (int) ceil($value / $max * 5));
    }
}
