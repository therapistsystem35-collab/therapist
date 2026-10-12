<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Services;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Core\Analytics\Support\AnalyticsBuckets;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminRevenueAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminSubscriptionAnalyticsRepository;
use App\Domains\Analytics\Admin\Support\AdminAnalyticsTime;
use Carbon\CarbonImmutable;

/**
 * Revenue and retention: MRR over time, MRR movements, churn, net revenue
 * retention, trial conversion, plan mix and monthly cohorts.
 *
 * Every figure is derived from subscription history, so nothing waits for
 * nightly snapshots. A plan-bearing subscription runs from its creation until
 * the earliest of: its term end (the profile's subscription end for the latest
 * plan-bearing subscription), the next plan-bearing subscription, or its
 * cancellation. It counts towards MRR while it runs when its plan is not a
 * free trial and it has a real (non-demo) paid payment; its MRR is the total
 * price spread over the billed months.
 */
final class AdminRevenueAnalyticsService
{
    public const int COHORT_MONTHS = 12;

    private const float EPSILON = 0.005;

    public function __construct(
        private readonly IAdminRevenueAnalyticsRepository $revenue,
        private readonly IAdminSubscriptionAnalyticsRepository $subscriptions,
    ) {}

    /** @return array{view: array<string, mixed>, export: list<array<string, mixed>>} */
    public function overview(AnalyticsPeriod $period): array
    {
        ['paid' => $paid, 'trials' => $trials] = $this->intervals($this->revenue->subscriptionHistory($period));

        $currency = $this->primaryCurrency($paid, $period);
        $otherCurrencies = array_values(array_diff(array_unique(array_column($paid, 'currency')), [$currency]));
        $paid = array_values(array_filter($paid, static fn (array $interval): bool => $interval['currency'] === $currency));

        $start = $period->from;
        $end = $period->effectiveTo();
        $opening = $this->mrrByTherapist($paid, $start);
        $current = $this->mrrByTherapist($paid, $end);
        $mrr = array_sum($current);
        $mrrOpen = array_sum($opening);

        $movements = $this->movements($period, $paid);
        $retention = $this->retention($opening, $current);
        $trial = $this->trialConversion($trials, $paid, $period->from, $period->to);
        $previousTrial = $period->compare ? $this->trialConversion($trials, $paid, $period->previousFrom, $period->previousTo) : null;
        $previousOpenMrr = $period->compare ? array_sum($this->mrrByTherapist($paid, $period->previousFrom)) : null;
        $cash = $this->cash($period, $currency);

        $paying = count($current);
        $payingOpen = count($opening);
        $netNew = $mrr - $mrrOpen;
        $compare = $period->compare;

        $cards = [
            $this->card('mrr', 'MRR', $mrr, $compare ? $mrrOpen : null, 'money', spark: ['labels' => $movements['labels'], 'values' => $movements['mrr']],
                hint: 'Monthly recurring revenue from paying therapists, as of now.'),
            $this->card('arr', 'ARR', $mrr * 12, $compare ? $mrrOpen * 12 : null, 'money',
                spark: ['labels' => $movements['labels'], 'values' => array_map(static fn (float $value): float => $value * 12, $movements['mrr'])],
                hint: 'MRR times 12.'),
            $this->card('net_new_mrr', 'Net new MRR', $netNew, $compare && $previousOpenMrr !== null ? $mrrOpen - $previousOpenMrr : null, 'money', signed: true,
                spark: ['labels' => $movements['labels'], 'values' => array_map(static fn (float $value): float => round($value - $mrrOpen, 2), $movements['mrr'])],
                hint: 'New plus expansion plus reactivation, minus contraction and churn.'),
            $this->card('paying', 'Paying therapists', $paying, $compare ? $payingOpen : null, 'count',
                spark: ['labels' => $movements['labels'], 'values' => $movements['paying']],
                hint: 'Therapists contributing MRR right now.'),
            $this->card('arpu', 'ARPU', $paying > 0 ? $mrr / $paying : null, $compare && $payingOpen > 0 ? $mrrOpen / $payingOpen : null, 'money',
                hint: 'Average MRR per paying therapist.'),
            $this->card('nrr', 'Net revenue retention', $retention['nrr'], null, 'percent',
                hint: 'MRR now from therapists who were paying at the start of the period, divided by their MRR then. Above 100% means expansion outweighs churn.'),
            $this->card('revenue_churn', 'Revenue churn', $retention['gross_churn'], null, 'percent', lowerIsBetter: true,
                hint: 'MRR lost to cancellations and downgrades, as a share of MRR at the start of the period.'),
            $this->card('trial_conversion', 'Trial to paid', $trial['rate'], $previousTrial['rate'] ?? null, 'percent', points: true,
                hint: 'Trials started in this period that have converted to a paid plan so far.'),
        ];

        $view = [
            'empty' => $paid === [] && $trial['started'] === 0 && $cash['amount'] == 0,
            'currency' => $currency,
            'other_currencies' => $otherCurrencies,
            'cards' => $cards,
            'cash' => $cash,
            'movements' => $movements,
            'retention' => [
                'opening_mrr' => round($mrrOpen, 2),
                'paying_open' => $payingOpen,
                'churned' => $retention['churned'],
                'logo_churn' => $payingOpen > 0 ? round($retention['churned'] / $payingOpen * 100, 1) : null,
                'nrr' => $retention['nrr'],
                'grr' => $retention['grr'],
            ],
            'trial' => $trial,
            'plan_mix' => $this->planMix($paid, $current, $end),
            'cohorts' => $this->cohorts($paid, $period),
        ];

        return ['view' => $view, 'export' => $this->exportBlocks($view)];
    }

    /**
     * Turns raw subscription rows into running intervals.
     *
     * @param  list<array<string, mixed>>  $history
     * @return array{paid: list<array<string, mixed>>, trials: list<array<string, mixed>>}
     */
    private function intervals(array $history): array
    {
        $paid = [];
        $trials = [];

        foreach (collect($history)->groupBy('therapist_id') as $therapistId => $rows) {
            $planBearing = $rows->filter(static fn (array $row): bool => $row['plan_id'] !== null)->values();
            $last = $planBearing->count() - 1;

            foreach ($planBearing as $index => $row) {
                $start = AdminAnalyticsTime::parse($row['created_at']);

                if ($start === null) {
                    continue;
                }

                $months = $this->billedMonths($row);
                $termEnd = match (true) {
                    $row['duration'] !== null && $row['duration'] > 0 => $start->addMonthsNoOverflow($row['duration']),
                    $row['duration_days'] !== null && $row['duration_days'] > 0 => $start->addDays($row['duration_days']),
                    default => $start->addMonthNoOverflow(),
                };

                if ($index === $last && $row['profile_ends_at'] !== null) {
                    $termEnd = AdminAnalyticsTime::parse($row['profile_ends_at']) ?? $termEnd;
                }

                $ends = [$termEnd];

                if ($index < $last) {
                    $ends[] = AdminAnalyticsTime::parse($planBearing[$index + 1]['created_at']);
                }

                if ($row['status'] === 'cancelled') {
                    $ends[] = AdminAnalyticsTime::parse($row['cancelled_at'] ?? $row['updated_at']);
                }

                $end = collect($ends)->filter()->min();

                if ($end === null || $end->lessThanOrEqualTo($start)) {
                    continue;
                }

                $interval = [
                    'therapist_id' => (int) $therapistId,
                    'start' => $start,
                    'end' => $end,
                    'plan' => (string) ($row['plan_name'] ?? 'Unknown plan'),
                    'billing' => $this->billingLabel($row),
                ];

                if ($row['is_free_trial']) {
                    $trials[] = $interval;
                } elseif ($row['paid_currency'] !== null && $row['total_price'] > 0) {
                    $paid[] = $interval + [
                        'currency' => (string) $row['paid_currency'],
                        'mrr' => round($row['total_price'] / $months, 2),
                    ];
                }
            }
        }

        return ['paid' => $paid, 'trials' => $trials];
    }

    /** @param  array<string, mixed>  $row */
    private function billedMonths(array $row): int
    {
        if ($row['duration'] !== null && $row['duration'] > 0) {
            return $row['duration'];
        }

        if ($row['duration_days'] !== null && $row['duration_days'] > 0) {
            return max(1, (int) round($row['duration_days'] / 30));
        }

        return 1;
    }

    /** @param  array<string, mixed>  $row */
    private function billingLabel(array $row): string
    {
        return match ($row['duration']) {
            1 => 'Monthly',
            12 => 'Annual',
            null => $row['duration_days'] !== null ? $row['duration_days'].' days' : 'Custom',
            default => $row['duration'].' months',
        };
    }

    /** @param  list<array<string, mixed>>  $paid */
    private function primaryCurrency(array $paid, AnalyticsPeriod $period): string
    {
        $totals = [];

        foreach ($paid as $interval) {
            $live = $this->runsAt($interval, $period->effectiveTo());
            $totals[$interval['currency']] = ($totals[$interval['currency']] ?? 0) + ($live ? $interval['mrr'] * 1000 : 1);
        }

        if ($totals === []) {
            return strtoupper((string) config('services.whish.currency', 'USD'));
        }

        arsort($totals);

        return (string) array_key_first($totals);
    }

    /** @param  array<string, mixed>  $interval */
    private function runsAt(array $interval, CarbonImmutable $at): bool
    {
        return $interval['start']->lessThanOrEqualTo($at) && $interval['end']->greaterThan($at);
    }

    /**
     * @param  list<array<string, mixed>>  $paid
     * @return array<int, float> therapist id => MRR, paying therapists only
     */
    private function mrrByTherapist(array $paid, CarbonImmutable $at): array
    {
        $out = [];

        foreach ($paid as $interval) {
            if ($this->runsAt($interval, $at)) {
                $out[$interval['therapist_id']] = ($out[$interval['therapist_id']] ?? 0.0) + $interval['mrr'];
            }
        }

        return array_filter($out, static fn (float $value): bool => $value > self::EPSILON);
    }

    /**
     * MRR at the end of each bucket and the movements inside it. Movements are
     * per therapist between the bucket's start and end, so they add up to the
     * change in MRR.
     *
     * @param  list<array<string, mixed>>  $paid
     * @return array<string, mixed>
     */
    private function movements(AnalyticsPeriod $period, array $paid): array
    {
        $buckets = $period->bucketKeys();
        $end = $period->effectiveTo();
        $firstPaid = [];

        foreach ($paid as $interval) {
            $id = $interval['therapist_id'];
            $firstPaid[$id] = isset($firstPaid[$id]) ? $firstPaid[$id]->min($interval['start']) : $interval['start'];
        }

        $series = ['mrr' => [], 'paying' => [], 'new' => [], 'expansion' => [], 'reactivation' => [], 'contraction' => [], 'churn' => []];
        $totals = ['new' => 0.0, 'expansion' => 0.0, 'reactivation' => 0.0, 'contraction' => 0.0, 'churn' => 0.0];
        $counts = ['new' => 0, 'reactivation' => 0, 'churn' => 0];

        foreach ($buckets as $index => $bucket) {
            $bucketStart = $this->bucketStart($bucket['key'], $period)->max($period->from);
            $bucketEnd = isset($buckets[$index + 1]) ? $this->bucketStart($buckets[$index + 1]['key'], $period)->min($end) : $end;
            $before = $this->mrrByTherapist($paid, $bucketStart);
            $after = $this->mrrByTherapist($paid, $bucketEnd);
            $row = ['new' => 0.0, 'expansion' => 0.0, 'reactivation' => 0.0, 'contraction' => 0.0, 'churn' => 0.0];

            foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $id) {
                $from = $before[$id] ?? 0.0;
                $to = $after[$id] ?? 0.0;

                if ($from <= self::EPSILON && $to > self::EPSILON) {
                    $kind = $firstPaid[$id]->lessThan($bucketStart) ? 'reactivation' : 'new';
                    $row[$kind] += $to;
                    $counts[$kind]++;
                } elseif ($from > self::EPSILON && $to <= self::EPSILON) {
                    $row['churn'] += $from;
                    $counts['churn']++;
                } elseif ($to - $from > self::EPSILON) {
                    $row['expansion'] += $to - $from;
                } elseif ($from - $to > self::EPSILON) {
                    $row['contraction'] += $from - $to;
                }
            }

            $series['mrr'][] = round(array_sum($after), 2);
            $series['paying'][] = count($after);

            foreach ($row as $kind => $amount) {
                $totals[$kind] += $amount;
                // Losses are drawn below the axis.
                $series[$kind][] = round(in_array($kind, ['contraction', 'churn'], true) ? -$amount : $amount, 2);
            }
        }

        return [
            'labels' => array_column($buckets, 'label'),
            'unit' => $period->bucketUnit(),
            'empty' => $paid === [],
            'totals' => array_map(static fn (float $value): float => round($value, 2), $totals),
            'counts' => $counts,
        ] + $series;
    }

    private function bucketStart(string $key, AnalyticsPeriod $period): CarbonImmutable
    {
        $date = strlen($key) === 7 ? $key.'-01' : $key;

        return CarbonImmutable::createFromFormat('!Y-m-d', $date, $period->timezone);
    }

    /**
     * Cohort view of the therapists paying at the start of the period.
     *
     * @param  array<int, float>  $opening
     * @param  array<int, float>  $current
     * @return array{nrr: float|null, grr: float|null, gross_churn: float|null, churned: int}
     */
    private function retention(array $opening, array $current): array
    {
        $base = array_sum($opening);

        if ($base <= self::EPSILON) {
            return ['nrr' => null, 'grr' => null, 'gross_churn' => null, 'churned' => 0];
        }

        $kept = 0.0;
        $floor = 0.0;
        $churned = 0;

        foreach ($opening as $id => $was) {
            $now = $current[$id] ?? 0.0;
            $kept += $now;
            $floor += min($now, $was);
            $churned += $now <= self::EPSILON ? 1 : 0;
        }

        return [
            'nrr' => round($kept / $base * 100, 1),
            'grr' => round($floor / $base * 100, 1),
            'gross_churn' => round(($base - $floor) / $base * 100, 1),
            'churned' => $churned,
        ];
    }

    /**
     * Therapists whose first trial started in [from, to), and how many of them
     * have started a paid subscription since.
     *
     * @param  list<array<string, mixed>>  $trials
     * @param  list<array<string, mixed>>  $paid
     * @return array{started: int, converted: int, rate: float|null, median_days: int|null}
     */
    private function trialConversion(array $trials, array $paid, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $firstTrial = [];

        foreach ($trials as $interval) {
            $id = $interval['therapist_id'];
            $firstTrial[$id] = isset($firstTrial[$id]) ? $firstTrial[$id]->min($interval['start']) : $interval['start'];
        }

        $cohort = array_filter($firstTrial, static fn (CarbonImmutable $start): bool => $start->greaterThanOrEqualTo($from) && $start->lessThan($to));
        $days = [];

        foreach ($cohort as $id => $trialStart) {
            $converted = collect($paid)
                ->filter(static fn (array $interval): bool => $interval['therapist_id'] === $id && $interval['start']->greaterThanOrEqualTo($trialStart))
                ->min(static fn (array $interval): int => (int) $trialStart->diffInDays($interval['start'], true));

            if ($converted !== null) {
                $days[] = $converted;
            }
        }

        sort($days);
        $started = count($cohort);

        return [
            'started' => $started,
            'converted' => count($days),
            'rate' => $started > 0 ? round(count($days) / $started * 100, 1) : null,
            'median_days' => $days !== [] ? $days[intdiv(count($days) - 1, 2)] : null,
        ];
    }

    /**
     * Paying therapists and MRR by plan and billing period, as of $at.
     *
     * @param  list<array<string, mixed>>  $paid
     * @param  array<int, float>  $current
     * @return array{rows: list<array<string, mixed>>, total: float}
     */
    private function planMix(array $paid, array $current, CarbonImmutable $at): array
    {
        $groups = [];

        foreach ($paid as $interval) {
            if (! isset($current[$interval['therapist_id']]) || ! $this->runsAt($interval, $at)) {
                continue;
            }

            $key = $interval['plan'].'|'.$interval['billing'];
            $groups[$key] ??= ['plan' => $interval['plan'], 'billing' => $interval['billing'], 'therapists' => [], 'mrr' => 0.0];
            $groups[$key]['therapists'][$interval['therapist_id']] = true;
            $groups[$key]['mrr'] += $interval['mrr'];
        }

        $total = array_sum(array_column($groups, 'mrr'));
        $rows = array_map(static fn (array $group): array => [
            'plan' => $group['plan'],
            'billing' => $group['billing'],
            'therapists' => count($group['therapists']),
            'mrr' => round($group['mrr'], 2),
            'share' => $total > 0 ? round($group['mrr'] / $total * 100, 1) : 0.0,
        ], array_values($groups));

        usort($rows, static fn (array $a, array $b): int => $b['mrr'] <=> $a['mrr']);

        return ['rows' => $rows, 'total' => round($total, 2)];
    }

    /**
     * Monthly cohorts by month of first payment over the last COHORT_MONTHS
     * months: how many are still paying at the end of each later month. Ignores
     * the date range; follows the plan and therapist filters.
     *
     * @param  list<array<string, mixed>>  $paid
     * @return array{columns: int, rows: list<array<string, mixed>>}
     */
    private function cohorts(array $paid, AnalyticsPeriod $period): array
    {
        $now = $period->now->setTimezone($period->timezone);
        $firstMonth = $now->startOfMonth()->subMonthsNoOverflow(self::COHORT_MONTHS - 1);
        $members = [];

        foreach ($paid as $interval) {
            $id = $interval['therapist_id'];
            $members[$id] = isset($members[$id]) ? $members[$id]->min($interval['start']) : $interval['start'];
        }

        $byMonth = [];

        foreach ($members as $id => $start) {
            $month = $start->setTimezone($period->timezone)->startOfMonth();

            if ($month->greaterThanOrEqualTo($firstMonth)) {
                $byMonth[$month->format('Y-m')][] = $id;
            }
        }

        ksort($byMonth);
        $rows = [];

        foreach ($byMonth as $key => $ids) {
            $month = CarbonImmutable::createFromFormat('!Y-m-d', $key.'-01', $period->timezone);
            $cells = [];

            for ($offset = 0; $month->addMonthsNoOverflow($offset)->lessThanOrEqualTo($now); $offset++) {
                $checkpoint = $month->addMonthsNoOverflow($offset + 1)->min($now);
                $paying = $this->mrrByTherapist($paid, $checkpoint);
                $retained = count(array_intersect($ids, array_keys($paying)));
                $cells[] = ['count' => $retained, 'percent' => round($retained / count($ids) * 100, 1)];
            }

            $rows[] = ['key' => $key, 'label' => $month->format('M Y'), 'size' => count($ids), 'cells' => $cells];
        }

        return ['columns' => $rows === [] ? 0 : max(array_map(static fn (array $row): int => count($row['cells']), $rows)), 'rows' => $rows];
    }

    /** @return array{amount: float, previous: float|null, change: array<string, mixed>|null, refunded: float, payers: int} */
    private function cash(AnalyticsPeriod $period, string $currency): array
    {
        $pick = static fn (array $rows): ?array => collect($rows)->firstWhere('currency', $currency);
        $current = $pick($this->subscriptions->revenue($period));
        $previous = $period->compare ? (float) ($pick($this->subscriptions->revenue($period, true))['amount'] ?? 0.0) : null;
        $amount = (float) ($current['amount'] ?? 0.0);

        return [
            'amount' => $amount,
            'previous' => $previous,
            'change' => $previous !== null ? AnalyticsBuckets::change($amount, $previous) : null,
            'refunded' => (float) ($pick($this->subscriptions->refunds($period))['amount'] ?? 0.0),
            'payers' => (int) ($current['payers'] ?? 0),
        ];
    }

    /**
     * @param  'money'|'count'|'percent'  $format
     * @param  array{labels: list<string>, values: list<float>}|null  $spark
     * @return array<string, mixed>
     */
    private function card(
        string $key,
        string $label,
        int|float|null $value,
        int|float|null $previous,
        string $format,
        ?array $spark = null,
        string $hint = '',
        bool $signed = false,
        bool $lowerIsBetter = false,
        bool $points = false,
    ): array {
        $change = null;

        if ($value !== null && $previous !== null) {
            if ($points || $signed) {
                // Rates and signed amounts compare as a difference, not a percentage of a percentage.
                $delta = round($value - $previous, 1);
                $change = [
                    'direction' => $delta > 0 ? 'up' : ($delta < 0 ? 'down' : 'flat'),
                    'absolute' => $delta,
                    'label' => $delta == 0 ? 'No change' : ($delta > 0 ? '+' : '').($points ? number_format($delta, 1).' pts' : number_format($delta, 2)),
                ];
            } else {
                $change = AnalyticsBuckets::change($value, $previous);
            }
        }

        if ($change !== null && $lowerIsBetter && in_array($change['direction'], ['up', 'down'], true)) {
            $change['tone'] = $change['direction'] === 'up' ? 'bad' : 'good';
        }

        return [
            'key' => $key,
            'label' => $label,
            'value' => $value === null ? null : round((float) $value, 2),
            'previous' => $previous === null ? null : round((float) $previous, 2),
            'change' => $change,
            'format' => $format,
            'signed' => $signed,
            'hint' => $hint,
            // A trend line needs at least two points and something other than zero to say anything.
            'spark' => $spark !== null && count($spark['values']) > 1 && max(array_map('abs', $spark['values'])) > 0 ? $spark : null,
            'kind' => 'state',
        ];
    }

    /**
     * @param  array<string, mixed>  $view
     * @return list<array<string, mixed>>
     */
    private function exportBlocks(array $view): array
    {
        $currency = $view['currency'];
        $movements = $view['movements'];

        return [
            [
                'title' => 'Revenue ('.$currency.')',
                'header' => ['Metric', 'Value', 'Previous', 'Change'],
                'rows' => array_merge(
                    array_map(static fn (array $card): array => [$card['label'], $card['value'], $card['previous'], $card['change']['label'] ?? ''], $view['cards']),
                    [['Cash collected', $view['cash']['amount'], $view['cash']['previous'], $view['cash']['change']['label'] ?? ''], ['Refunded', $view['cash']['refunded'], null, '']],
                ),
            ],
            [
                'title' => 'MRR movements ('.$currency.')',
                'header' => ['Bucket', 'MRR at end', 'New', 'Expansion', 'Reactivation', 'Contraction', 'Churn'],
                'rows' => array_map(static fn (string $label, int $i): array => [
                    $label, $movements['mrr'][$i], $movements['new'][$i], $movements['expansion'][$i],
                    $movements['reactivation'][$i], abs($movements['contraction'][$i]), abs($movements['churn'][$i]),
                ], $movements['labels'], array_keys($movements['labels'])),
            ],
            [
                'title' => 'Plan mix ('.$currency.')',
                'header' => ['Plan', 'Billing', 'Paying therapists', 'MRR', 'Share of MRR'],
                'rows' => array_map(static fn (array $row): array => [$row['plan'], $row['billing'], $row['therapists'], $row['mrr'], $row['share'].'%'], $view['plan_mix']['rows']),
            ],
            [
                'title' => 'Paid cohorts (still paying at the end of each month)',
                'header' => array_merge(['First paid', 'Therapists'], array_map(static fn (int $i): string => 'Month '.$i, range(0, max(0, $view['cohorts']['columns'] - 1)))),
                'rows' => array_map(static fn (array $row): array => array_merge(
                    [$row['label'], $row['size']],
                    array_map(static fn (array $cell): string => $cell['count'].' ('.$cell['percent'].'%)', $row['cells']),
                ), $view['cohorts']['rows']),
            ],
        ];
    }
}
