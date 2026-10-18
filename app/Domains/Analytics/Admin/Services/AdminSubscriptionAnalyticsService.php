<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Services;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminSubscriptionAnalyticsRepository;

/** The subscription status donut. */
final class AdminSubscriptionAnalyticsService
{
    public function __construct(
        private readonly IAdminSubscriptionAnalyticsRepository $subscriptions,
    ) {}

    /**
     * Slices partition the subscribed therapists exactly: expiring (0-30 days) takes
     * precedence over auto-grace, trial, paying and complimentary. Cancelled in the
     * period is reported separately and is not part of the total.
     *
     * @param  list<array<string, mixed>>  $roster
     * @return array<string, mixed>
     */
    public function statusChart(AnalyticsPeriod $period, array $roster): array
    {
        $counts = ['paying' => 0, 'complimentary' => 0, 'trial' => 0, 'in_grace' => 0, 'expiring' => 0];

        foreach ($roster as $row) {
            if (! $row['subscribed']) {
                continue;
            }

            if ($row['expiring_30']) {
                $counts['expiring']++;
            } elseif ($row['in_grace']) {
                // Auto-grace subscriptions are subscribed; post-expiry grace is not and is skipped above.
                $counts['in_grace']++;
            } elseif ($row['trial']) {
                $counts['trial']++;
            } elseif ($row['paying']) {
                $counts['paying']++;
            } elseif ($row['complimentary']) {
                $counts['complimentary']++;
            }
        }

        $cancelled = $this->subscriptions->cancelledCount($period);
        $subscribed = array_sum($counts);

        $slices = [
            ['key' => 'paying', 'label' => 'Paying', 'color' => 'teal', 'filters' => []],
            ['key' => 'complimentary', 'label' => 'Complimentary', 'color' => 'teal-soft', 'filters' => []],
            ['key' => 'trial', 'label' => 'Trial', 'color' => 'slate', 'filters' => ['trial_no_patient']],
            ['key' => 'in_grace', 'label' => 'In grace', 'color' => 'amber', 'filters' => ['in_grace']],
            ['key' => 'expiring', 'label' => 'Expiring (0 to 30 days)', 'color' => 'amber-soft', 'filters' => ['expiring_inactive']],
        ];

        foreach ($slices as &$slice) {
            $slice['value'] = $counts[$slice['key']];
            $slice['percent'] = $subscribed > 0 ? round($counts[$slice['key']] / $subscribed * 100, 1) : 0.0;
        }
        unset($slice);

        return ['slices' => $slices, 'total' => $subscribed, 'cancelled' => $cancelled, 'empty' => $subscribed === 0 && $cancelled === 0];
    }
}
