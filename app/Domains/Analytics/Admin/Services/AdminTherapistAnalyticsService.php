<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Services;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminAiAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminMessagingAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminPatientAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminSessionAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminTherapistAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminUsageAnalyticsRepository;
use App\Domains\Analytics\Admin\Support\AdminAnalyticsDefinitions as Rules;
use App\Domains\Analytics\Admin\Support\AdminAnalyticsTime;

/** Funnel, engagement, distributions, top therapists and the needs-attention list. */
final class AdminTherapistAnalyticsService
{
    private const array TOP_METRICS = [
        'sessions' => 'Sessions',
        'new_patients' => 'New patients',
        'cases_opened' => 'Cases opened',
        'whatsapp_sent' => 'WhatsApp sent',
        'ai_requests' => 'AI requests',
        'active_days' => 'Active days',
        'active_hours' => 'Active hours',
    ];

    public function __construct(
        private readonly IAdminTherapistAnalyticsRepository $therapists,
        private readonly IAdminPatientAnalyticsRepository $patients,
        private readonly IAdminSessionAnalyticsRepository $sessions,
        private readonly IAdminMessagingAnalyticsRepository $messaging,
        private readonly IAdminAiAnalyticsRepository $ai,
        private readonly IAdminUsageAnalyticsRepository $usage,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $roster
     * @return array{view: array<string, mixed>, export: list<array<string, mixed>>}
     */
    public function engagement(AnalyticsPeriod $period, array $roster): array
    {
        $funnel = $this->funnel($period, $roster);
        $segments = $this->segments($period, $roster);
        $weekly = $this->weeklyActive($period);

        return [
            'view' => ['funnel' => $funnel, 'segments' => $segments, 'weekly' => $weekly],
            'export' => [
                [
                    'title' => 'Therapist funnel',
                    'header' => ['Step', 'Count', 'Conversion from previous step'],
                    'rows' => array_map(static fn (array $step): array => [$step['label'], $step['value'], $step['conversion'] !== null ? $step['conversion'].'%' : ''], $funnel['steps']),
                ],
                [
                    'title' => 'Engagement segments',
                    'header' => ['Segment', 'Therapists'],
                    'rows' => array_map(static fn (array $slice): array => [$slice['label'], $slice['value']], $segments['slices']),
                ],
                [
                    'title' => 'Weekly active therapists',
                    'header' => ['Week of', 'Active therapists'],
                    'rows' => array_map(null, $weekly['labels'], $weekly['values']),
                ],
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $roster
     * @return array{view: array<string, mixed>, export: list<array<string, mixed>>}
     */
    public function distributions(AnalyticsPeriod $period, array $roster): array
    {
        $subscribed = array_values(array_filter($roster, static fn (array $row): bool => (bool) $row['subscribed']));
        $patientCounts = $this->patients->patientRowCountsByTherapist($period);
        $sessionCounts = $this->sessions->completedByTherapist($period);

        $patients = $this->histogram($subscribed, $patientCounts, Rules::PATIENT_BINS, 'patients');
        $sessions = $this->histogram($subscribed, $sessionCounts, Rules::SESSION_BINS, 'sessions');

        return [
            'view' => ['patients' => $patients, 'sessions' => $sessions],
            'export' => [
                ['title' => 'Patients per therapist', 'header' => ['Range', 'Subscribed therapists'], 'rows' => array_map(null, $patients['labels'], $patients['values'])],
                ['title' => 'Sessions per therapist', 'header' => ['Range', 'Subscribed therapists'], 'rows' => array_map(null, $sessions['labels'], $sessions['values'])],
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $roster
     * @return array{view: array<string, mixed>, export: list<array<string, mixed>>}
     */
    public function top(AnalyticsPeriod $period, array $roster): array
    {
        $maps = [
            'sessions' => $this->sessions->completedByTherapist($period),
            'new_patients' => $this->patients->newPatientRowsByTherapist($period),
            'cases_opened' => $this->patients->casesOpenedByTherapist($period),
            'whatsapp_sent' => $this->messaging->sentByTherapist($period),
            'ai_requests' => $this->ai->requestsByTherapist($period),
            'active_days' => $this->therapists->activeDaysByTherapist($period),
            'active_hours' => $this->usage->activeHoursByTherapist($period),
        ];

        $metrics = [];
        $exportRows = [];

        foreach (self::TOP_METRICS as $key => $label) {
            $rows = [];

            foreach ($roster as $row) {
                $value = (int) ($maps[$key][$row['user_id']] ?? 0);

                if ($value > 0) {
                    $rows[] = [
                        'profile_id' => $row['profile_id'],
                        'name' => $row['name'],
                        'plan' => $row['plan_name'] ?? 'No plan',
                        'value' => $value,
                    ];
                }
            }

            usort($rows, static fn (array $a, array $b): int => [$b['value'], $a['name']] <=> [$a['value'], $b['name']]);
            $metrics[$key] = ['label' => $label, 'rows' => array_slice($rows, 0, 10)];

            foreach ($metrics[$key]['rows'] as $rank => $row) {
                $exportRows[] = [$label, $rank + 1, $row['name'], $row['plan'], $row['value']];
            }
        }

        return [
            'view' => ['metrics' => $metrics, 'hidden' => $period->therapistId !== null],
            'export' => [['title' => 'Top therapists', 'header' => ['Metric', 'Rank', 'Therapist', 'Plan', 'Value'], 'rows' => $exportRows]],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $roster
     * @return array{view: array<string, mixed>, export: list<array<string, mixed>>}
     */
    public function attention(AnalyticsPeriod $period, array $roster): array
    {
        $withPatients = $this->patients->therapistIdsWithPatients();
        $withAppointments = $this->sessions->therapistIdsWithAppointments();
        $failures = $this->messaging->failedRemindersByTherapist($period);
        $now = $period->now;
        $items = [];

        foreach ($roster as $row) {
            $seen = AdminAnalyticsTime::parse($row['last_seen_at'] ?? null);
            $inactiveDays = $seen === null ? PHP_INT_MAX : (int) $seen->diffInDays($now, true);
            $id = $row['user_id'];
            $missingStep = match (true) {
                ! $row['claimed'] => 'account_not_claimed',
                ! isset($withPatients[$id]) => 'no_patient',
                ! isset($withAppointments[$id]) => 'no_appointment',
                default => null,
            };
            $trialStart = AdminAnalyticsTime::parse($row['sub_created_at'] ?? null) ?? AdminAnalyticsTime::parse($row['profile_created_at']);
            $created = AdminAnalyticsTime::parse($row['profile_created_at']);

            $reasons = array_keys(array_filter([
                'expiring_inactive' => $row['expiring_7'] && $inactiveDays >= Rules::ATTENTION_EXPIRING_INACTIVE_DAYS,
                'paying_inactive' => $row['paying'] && $inactiveDays >= Rules::ATTENTION_PAYING_INACTIVE_DAYS,
                'in_grace' => $row['in_grace'],
                'trial_no_patient' => $row['trial'] && ! isset($withPatients[$id])
                    && $trialStart !== null && $trialStart->lessThanOrEqualTo($now->subDays(Rules::ATTENTION_TRIAL_NO_PATIENT_DAYS)),
                'account_not_claimed' => $missingStep === 'account_not_claimed' && $this->oldEnough($row['subscribed'], $created, $now),
                'no_patient' => $missingStep === 'no_patient' && $this->oldEnough($row['subscribed'], $created, $now),
                'no_appointment' => $missingStep === 'no_appointment' && $this->oldEnough($row['subscribed'], $created, $now),
                'reminders_failing' => ($failures[$id] ?? 0) >= Rules::ATTENTION_REMINDER_FAILURES,
            ]));

            if ($reasons === []) {
                continue;
            }

            $items[] = [
                'profile_id' => $row['profile_id'],
                'name' => $row['name'],
                'plan' => $row['plan_name'] ?? 'No plan',
                'reason' => $reasons[0],
                'reason_label' => Rules::ATTENTION_REASONS[$reasons[0]],
                'extra' => array_map(static fn (string $key): string => Rules::ATTENTION_REASONS[$key], array_slice($reasons, 1)),
                'reasons' => $reasons,
                'last_seen' => $seen?->setTimezone($period->timezone)->format('M j, Y'),
                'last_seen_days' => $seen === null ? null : $inactiveDays,
                'ends_at' => AdminAnalyticsTime::parse($row['ends_at'] ?? null)?->setTimezone($period->timezone)->format('M j, Y'),
                'sort' => [array_search($reasons[0], array_keys(Rules::ATTENTION_REASONS), true), $seen?->getTimestamp() ?? 0],
            ];
        }

        usort($items, static fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);
        $rows = array_map(static function (array $item): array {
            unset($item['sort']);

            return $item;
        }, array_slice($items, 0, 25));

        return [
            'view' => ['rows' => $rows, 'total' => count($items), 'reasons' => Rules::ATTENTION_REASONS],
            'export' => [[
                'title' => 'Needs attention',
                'header' => ['Therapist', 'Plan', 'Reason', 'Other reasons', 'Last seen', 'Subscription ends'],
                'rows' => array_map(static fn (array $row): array => [
                    $row['name'], $row['plan'], $row['reason_label'], implode('; ', $row['extra']), $row['last_seen'] ?? 'Never', $row['ends_at'] ?? '',
                ], $rows),
            ]],
        ];
    }

    /** Subscribed and created at least ATTENTION_TRIAL_NO_PATIENT_DAYS ago. */
    private function oldEnough(mixed $subscribed, ?\Carbon\CarbonImmutable $created, \Carbon\CarbonImmutable $now): bool
    {
        return (bool) $subscribed && $created !== null && $created->lessThanOrEqualTo($now->subDays(Rules::ATTENTION_TRIAL_NO_PATIENT_DAYS));
    }

    /**
     * @param  list<array<string, mixed>>  $roster
     * @return array<string, mixed>
     */
    private function funnel(AnalyticsPeriod $period, array $roster): array
    {
        $withPatients = $this->patients->therapistIdsWithPatients();
        $withAppointments = $this->sessions->therapistIdsWithAppointments();
        $from = $period->storageFrom();
        $to = $period->storageTo();

        $cohort = array_filter($roster, static function (array $row) use ($from, $to): bool {
            $created = AdminAnalyticsTime::parse($row['profile_created_at']);

            return $created !== null && $created->greaterThanOrEqualTo($from) && $created->lessThan($to);
        });

        $activated = array_filter($cohort, static fn (array $row): bool => $row['claimed']
            && isset($withPatients[$row['user_id']]) && isset($withAppointments[$row['user_id']]));
        $paying = array_filter($cohort, static fn (array $row): bool => (bool) $row['has_real_payment']);

        $leads = $this->therapists->leadsCreated($period);
        $counts = [
            ['key' => 'leads', 'label' => 'Leads', 'value' => $leads],
            ['key' => 'signed_up', 'label' => 'Signed up', 'value' => count($cohort)],
            ['key' => 'activated', 'label' => 'Activated', 'value' => count($activated)],
            ['key' => 'paying', 'label' => 'Paying', 'value' => count($paying)],
        ];

        // Without leads the funnel starts at Signed up; percentages are always
        // relative to the first visible step and to the previous visible step.
        if ($leads === 0) {
            array_shift($counts);
        }

        $first = $counts[0]['value'];

        foreach ($counts as $index => &$step) {
            $previous = $counts[$index - 1]['value'] ?? null;
            $step['conversion'] = $previous !== null && $previous > 0 ? round($step['value'] / $previous * 100, 1) : null;
            $step['of_first'] = $index > 0 && $first > 0 ? round($step['value'] / $first * 100, 1) : null;
        }
        unset($step);

        return [
            'steps' => $counts,
            'note' => $leads === 0 ? 'No linked leads in this period' : null,
            'empty' => array_sum(array_column($counts, 'value')) === 0,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $roster
     * @return array<string, mixed>
     */
    private function segments(AnalyticsPeriod $period, array $roster): array
    {
        $completed = $this->sessions->completedByTherapist($period);
        $end = $period->effectiveTo();
        $weeks = max(1.0, $period->from->diffInDays($end, true) / 7);
        $now = $period->now;
        $counts = ['power' => 0, 'active' => 0, 'at_risk' => 0, 'dormant' => 0];
        $subscribed = 0;

        foreach ($roster as $row) {
            if (! $row['subscribed']) {
                continue;
            }

            $subscribed++;
            $seen = AdminAnalyticsTime::parse($row['last_seen_at'] ?? null);

            if ($seen !== null && $seen->greaterThanOrEqualTo($now->subDays(Rules::ACTIVE_WINDOW_DAYS))) {
                $perWeek = ($completed[$row['user_id']] ?? 0) / $weeks;
                $counts[$perWeek >= Rules::POWER_SESSIONS_PER_WEEK ? 'power' : 'active']++;
            } elseif ($seen !== null && $seen->greaterThanOrEqualTo($now->subDays(Rules::AT_RISK_DAYS))) {
                $counts['at_risk']++;
            } else {
                $counts['dormant']++;
            }
        }

        $labels = ['power' => 'Power', 'active' => 'Active', 'at_risk' => 'At risk', 'dormant' => 'Dormant'];
        $colors = ['power' => 'teal', 'active' => 'teal-soft', 'at_risk' => 'amber', 'dormant' => 'slate-soft'];

        return [
            'slices' => array_map(static fn (string $key): array => [
                'key' => $key,
                'label' => $labels[$key],
                'value' => $counts[$key],
                'percent' => $subscribed > 0 ? round($counts[$key] / $subscribed * 100, 1) : 0.0,
                'color' => $colors[$key],
            ], array_keys($counts)),
            'total' => $subscribed,
            'empty' => $subscribed === 0,
        ];
    }

    /** @return array<string, mixed> */
    private function weeklyActive(AnalyticsPeriod $period): array
    {
        $rows = $this->therapists->weeklyActiveSeries($period)->keyBy('bucket_key');
        $keys = $period->weekKeys();
        $startedOn = $this->therapists->activityTrackingStartedOn();

        return [
            'labels' => array_column($keys, 'label'),
            'values' => array_map(static fn (array $bucket): int => (int) ($rows->get($bucket['key'])->aggregate ?? 0), $keys),
            'tracking_started_on' => $startedOn !== null && $startedOn > $period->dateFrom() ? $startedOn : null,
            'empty' => $startedOn === null || $keys === [],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $therapists
     * @param  array<int, int>  $counts  therapist user id => value
     * @param  array<int, array{0: int, 1: int|null, 2: string}>  $bins
     * @return array{labels: list<string>, values: list<int>, total: int}
     */
    private function histogram(array $therapists, array $counts, array $bins, string $unit): array
    {
        $values = array_fill(0, count($bins), 0);

        foreach ($therapists as $row) {
            $count = (int) ($counts[$row['user_id']] ?? 0);

            foreach ($bins as $index => [$min, $max]) {
                if ($count >= $min && ($max === null || $count <= $max)) {
                    $values[$index]++;

                    break;
                }
            }
        }

        return [
            'labels' => array_map(static fn (array $bin): string => $bin[2], $bins),
            'values' => $values,
            'total' => count($therapists),
            'unit' => $unit,
        ];
    }
}
