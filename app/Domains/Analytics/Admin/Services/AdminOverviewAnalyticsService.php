<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Services;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Core\Analytics\Support\AnalyticsBuckets;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminAiAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminAnalyticsSnapshotRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminMessagingAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminPatientAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminSessionAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminSubscriptionAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminTherapistAnalyticsRepository;
use App\Domains\Analytics\Admin\Support\AdminAnalyticsDefinitions;
use App\Domains\Analytics\Admin\Support\AdminAnalyticsTime;
use App\Domains\Analytics\Admin\Support\AdminKpiCard;
use Carbon\CarbonImmutable;

/** The two KPI rows and the revenue strip. */
final class AdminOverviewAnalyticsService
{
    public function __construct(
        private readonly IAdminTherapistAnalyticsRepository $therapists,
        private readonly IAdminPatientAnalyticsRepository $patients,
        private readonly IAdminSessionAnalyticsRepository $sessions,
        private readonly IAdminMessagingAnalyticsRepository $messaging,
        private readonly IAdminAiAnalyticsRepository $ai,
        private readonly IAdminSubscriptionAnalyticsRepository $subscriptions,
        private readonly IAdminAnalyticsSnapshotRepository $snapshots,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $roster
     * @return array{view: array<string, mixed>, export: list<array<string, mixed>>}
     */
    public function primaryRow(AnalyticsPeriod $period, array $roster): array
    {
        $compare = $period->compare;
        $state = $compare ? $this->snapshots->stateTotalsOn($this->previousEndDate($period), $period) : null;
        $stateSeries = $this->snapshots->stateSeries($period);
        $weekly = $this->weeklyActive($period);
        $tomorrow = $period->now->addDay()->format('M j');

        $newTherapists = AnalyticsBuckets::fill($period, $this->therapists->newTherapistsSeries($period), ['aggregate']);
        $newPatients = AnalyticsBuckets::fill($period, $this->patients->newAccountsSeries($period), ['aggregate']);
        $completed = AnalyticsBuckets::fill($period, $this->sessions->sessionSeries($period), ['confirmed', 'auto']);
        $completedValues = array_map(
            static fn (int|float $confirmed, int|float $auto): int|float => $confirmed + $auto,
            $completed['series']['confirmed'],
            $completed['series']['auto'],
        );

        $activeNow = count(array_filter($roster, fn (array $row): bool => $this->seenWithinWeek($row, $period)));
        $previousActive = $compare ? $this->previousWeeklyActive($period) : null;

        $cards = [
            AdminKpiCard::make('subscribed', 'Subscribed therapists', $this->count($roster, 'subscribed'), $state['active'] ?? null,
                $this->stateSpark($period, $stateSeries, 'active'), compare: $compare, kind: 'state', trendFrom: $tomorrow),
            AdminKpiCard::make('active_week', 'Active this week', $activeNow, $previousActive, $weekly['spark'],
                note: $weekly['note'], compare: $compare, kind: 'state', trendFrom: $tomorrow),
            AdminKpiCard::make('paying', 'Paying therapists', $this->count($roster, 'paying'), $state['paying'] ?? null,
                $this->stateSpark($period, $stateSeries, 'paying'), compare: $compare, kind: 'state', trendFrom: $tomorrow),
            AdminKpiCard::make('new_therapists', 'New therapists', array_sum($newTherapists['series']['aggregate']),
                $compare ? $this->therapists->newTherapistsCount($period, true) : null,
                AdminKpiCard::sparkFrom($newTherapists, 'aggregate'), compare: $compare),
            AdminKpiCard::make('new_patients', 'New patients', array_sum($newPatients['series']['aggregate']),
                $compare ? $this->patients->newAccountsCount($period, true) : null,
                AdminKpiCard::sparkFrom($newPatients, 'aggregate'), compare: $compare),
            AdminKpiCard::make('sessions_completed', 'Sessions completed', array_sum($completedValues),
                $compare ? $this->sessions->completedCount($period, true) : null,
                ['labels' => $completed['labels'], 'values' => $completedValues], compare: $compare),
        ];

        return ['view' => ['cards' => $cards], 'export' => [$this->block('Key metrics (primary)', $cards)]];
    }

    /**
     * @param  list<array<string, mixed>>  $roster
     * @return array{view: array<string, mixed>, export: list<array<string, mixed>>}
     */
    public function secondaryRow(AnalyticsPeriod $period, array $roster): array
    {
        $compare = $period->compare;
        $state = $compare ? $this->snapshots->stateTotalsOn($this->previousEndDate($period), $period) : null;
        $stateSeries = $this->snapshots->stateSeries($period);
        $tomorrow = $period->now->addDay()->format('M j');

        $cases = AnalyticsBuckets::fill($period, $this->patients->casesOpenedSeries($period), ['aggregate']);
        $ai = AnalyticsBuckets::fill($period, $this->ai->series($period), ['success', 'failed']);
        $aiValues = array_map(
            static fn (int|float $ok, int|float $bad): int|float => $ok + $bad,
            $ai['series']['success'],
            $ai['series']['failed'],
        );
        $aiTotals = $this->ai->totals($period);
        $messages = $this->messaging->totals($period);
        $messageSeries = $this->messageSeries($period);

        $cards = [
            AdminKpiCard::make('trials', 'Trials', $this->count($roster, 'trial'), $state['trial'] ?? null,
                $this->stateSpark($period, $stateSeries, 'trial'), compare: $compare, kind: 'state', trendFrom: $tomorrow),
            AdminKpiCard::make('in_grace', 'In grace', $this->count($roster, 'in_grace'), $state['in_grace'] ?? null,
                $this->stateSpark($period, $stateSeries, 'in_grace'), compare: $compare, kind: 'state', trendFrom: $tomorrow),
            AdminKpiCard::make('expiring_7', 'Expiring in 7 days', $this->count($roster, 'expiring_7'), null, null,
                note: 'next 7 days', compare: false, kind: 'state'),
            AdminKpiCard::make('cases_opened', 'Cases opened', array_sum($cases['series']['aggregate']),
                $compare ? $this->patients->casesOpenedCount($period, true) : null,
                AdminKpiCard::sparkFrom($cases, 'aggregate'), compare: $compare),
            AdminKpiCard::make('whatsapp_sent', 'WhatsApp sent', $messages['sent'],
                $compare ? $this->messaging->totals($period, true)['sent'] : null,
                $messageSeries, secondary: $messages['failed'] > 0 ? ['text' => $messages['failed'].' failed', 'tone' => 'negative'] : null,
                compare: $compare),
            AdminKpiCard::make('ai_requests', 'AI requests', $aiTotals['requests'],
                $compare ? $this->ai->totals($period, true)['requests'] : null,
                ['labels' => $ai['labels'], 'values' => $aiValues], compare: $compare),
        ];

        $revenue = $this->revenueStrip($period);

        return [
            'view' => ['cards' => $cards, 'revenue' => $revenue],
            'export' => [
                $this->block('Key metrics (secondary)', $cards),
                [
                    'title' => 'Revenue',
                    'header' => ['Currency', 'Gross paid', 'Previous', 'Change', 'Average per paying therapist', 'Refunded'],
                    'rows' => array_map(static fn (array $row): array => [
                        $row['currency'], $row['amount'], $row['previous'], $row['change']['label'] ?? '', $row['average'], $row['refunded'],
                    ], $revenue),
                ],
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function revenueStrip(AnalyticsPeriod $period): array
    {
        $current = collect($this->subscriptions->revenue($period))->keyBy('currency');
        $previous = $period->compare ? collect($this->subscriptions->revenue($period, true))->keyBy('currency') : null;
        $refunds = collect($this->subscriptions->refunds($period))->keyBy('currency');

        $currencies = $current->keys()->merge($refunds->keys())->unique()->values();

        return $currencies->map(function (string $currency) use ($current, $previous, $refunds): array {
            $row = $current->get($currency, ['amount' => 0.0, 'payers' => 0]);
            $prior = $previous?->get($currency)['amount'] ?? ($previous !== null ? 0.0 : null);

            return [
                'currency' => $currency,
                'amount' => (float) $row['amount'],
                'previous' => $prior,
                'change' => $prior !== null ? AnalyticsBuckets::change((float) $row['amount'], (float) $prior) : null,
                'average' => $row['payers'] > 0 ? round($row['amount'] / $row['payers'], 2) : null,
                'payers' => (int) $row['payers'],
                'refunded' => (float) ($refunds->get($currency)['amount'] ?? 0.0),
            ];
        })->all();
    }

    /** @return array{labels: list<string>, values: list<int|float>} */
    private function messageSeries(AnalyticsPeriod $period): array
    {
        $rows = collect($this->messaging->series($period))
            ->groupBy('bucket_key')
            ->map(static fn ($group, $key): object => (object) ['bucket_key' => $key, 'sent' => $group->sum('sent')]);

        $filled = AnalyticsBuckets::fill($period, $rows, ['sent']);

        return AdminKpiCard::sparkFrom($filled, 'sent');
    }

    /**
     * Weekly active therapists. The sparkline uses user_daily_activity, which
     * only exists from the day tracking started.
     *
     * @return array{spark: array{labels: list<string>, values: list<int|float|null>}|null, note: string|null}
     */
    private function weeklyActive(AnalyticsPeriod $period): array
    {
        $rows = $this->therapists->weeklyActiveSeries($period)->keyBy('bucket_key');
        $keys = $period->weekKeys();
        $values = array_map(static fn (array $bucket): int => (int) ($rows->get($bucket['key'])->aggregate ?? 0), $keys);
        $startedOn = $this->therapists->activityTrackingStartedOn();

        return [
            'spark' => $startedOn === null ? null : ['labels' => array_column($keys, 'label'), 'values' => $values],
            'note' => $startedOn !== null && $startedOn > $period->dateFrom() ? 'Tracking started '.$startedOn : null,
        ];
    }

    private function previousWeeklyActive(AnalyticsPeriod $period): ?int
    {
        $startedOn = $this->therapists->activityTrackingStartedOn();
        $end = CarbonImmutable::parse($period->previousDateTo(), 'UTC');
        $start = $end->subDays(AdminAnalyticsDefinitions::ACTIVE_WINDOW_DAYS);

        if ($startedOn === null || $startedOn > $start->toDateString()) {
            return null;
        }

        return $this->therapists->distinctActiveBetween($start->toDateString(), $end->toDateString(), $period);
    }

    /** @param  array<string, mixed>  $row */
    private function seenWithinWeek(array $row, AnalyticsPeriod $period): bool
    {
        $seen = AdminAnalyticsTime::parse($row['last_seen_at'] ?? null);

        return (bool) $row['is_active'] && $seen !== null
            && $seen->greaterThanOrEqualTo($period->now->subDays(AdminAnalyticsDefinitions::ACTIVE_WINDOW_DAYS));
    }

    /** @param  list<array<string, mixed>>  $roster */
    private function count(array $roster, string $flag): int
    {
        return count(array_filter($roster, static fn (array $row): bool => (bool) $row[$flag]));
    }

    /** Last day of the previous period: the state to compare "now" against. */
    private function previousEndDate(AnalyticsPeriod $period): string
    {
        return CarbonImmutable::parse($period->previousDateTo(), 'UTC')->subDay()->toDateString();
    }

    /**
     * @param  array<string, array<string, int>>  $series  date => totals
     * @return array{labels: list<string>, values: list<int|null>}|null
     */
    private function stateSpark(AnalyticsPeriod $period, array $series, string $metric): ?array
    {
        if ($series === []) {
            return null;
        }

        $byBucket = [];

        foreach ($series as $date => $totals) {
            $key = $period->bucketKeyForDate($date);

            if ($key !== null) {
                $byBucket[$key] = $totals[$metric] ?? 0;
            }
        }

        $skeleton = $period->bucketKeys();

        return [
            'labels' => array_column($skeleton, 'label'),
            'values' => array_map(static fn (array $bucket): ?int => $byBucket[$bucket['key']] ?? null, $skeleton),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $cards
     * @return array{title: string, header: list<string>, rows: list<list<mixed>>}
     */
    private function block(string $title, array $cards): array
    {
        return ['title' => $title, 'header' => ['Metric', 'Value', 'Previous', 'Change'], 'rows' => AdminKpiCard::exportRows($cards)];
    }
}
