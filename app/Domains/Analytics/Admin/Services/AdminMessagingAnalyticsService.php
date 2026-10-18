<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Services;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Core\Analytics\Support\AnalyticsBuckets;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminAiAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminMessagingAnalyticsRepository;
use App\Domains\Analytics\Admin\Support\AdminAnalyticsDefinitions as Rules;

/** WhatsApp and AI usage over time (row 7). */
final class AdminMessagingAnalyticsService
{
    private const array GROUP_LABELS = [
        'all' => 'All',
        'reminder_clinic' => 'Clinic reminder',
        'reminder_private' => 'Private reminder',
        'activation' => 'Activation',
        'subscription_expiry' => 'Subscription expiry',
    ];

    public function __construct(
        private readonly IAdminMessagingAnalyticsRepository $messaging,
        private readonly IAdminAiAnalyticsRepository $ai,
    ) {}

    /** @return array{view: array<string, mixed>, export: list<array<string, mixed>>} */
    public function usage(AnalyticsPeriod $period): array
    {
        $whatsapp = $this->whatsapp($period);
        $ai = $this->aiChart($period);

        $waRows = [];

        foreach ($whatsapp['labels'] as $index => $label) {
            foreach (array_keys(self::GROUP_LABELS) as $group) {
                $waRows[] = [
                    $label,
                    self::GROUP_LABELS[$group],
                    $whatsapp['groups'][$group]['sent'][$index],
                    $whatsapp['groups'][$group]['delivered'][$index],
                    $whatsapp['groups'][$group]['failed'][$index],
                ];
            }
        }

        return [
            'view' => ['whatsapp' => $whatsapp, 'ai' => $ai],
            'export' => [
                ['title' => 'WhatsApp messages', 'header' => ['Bucket', 'Template group', 'Sent', 'Delivered', 'Failed'], 'rows' => $waRows],
                ['title' => 'AI usage', 'header' => ['Bucket', 'Successful requests', 'Failed requests', 'Total tokens'], 'rows' => array_map(null, $ai['labels'], $ai['success'], $ai['failed'], $ai['tokens'])],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function whatsapp(AnalyticsPeriod $period): array
    {
        $rows = collect($this->messaging->series($period));
        $skeleton = $period->bucketKeys();
        $deliveryStart = $this->messaging->deliveryTrackingStartedOn();
        $deliveredFrom = $deliveryStart !== null ? $period->bucketKeyForDate(max($deliveryStart, $period->dateFrom())) : null;
        $keys = array_column($skeleton, 'key');
        $firstIndex = $deliveredFrom !== null ? array_search($deliveredFrom, $keys, true) : false;
        $groups = [];

        foreach (Rules::WHATSAPP_GROUPS as $group => $templates) {
            $scoped = $templates === null ? $rows : $rows->whereIn('template_key', $templates);
            $byBucket = $scoped->groupBy('bucket_key');
            $sent = $delivered = $failed = [];

            foreach ($keys as $index => $key) {
                $bucket = $byBucket->get($key, collect());
                $sent[] = (int) $bucket->sum('sent');
                $failed[] = (int) $bucket->sum('failed');
                $delivered[] = ($firstIndex !== false && $index >= $firstIndex) ? (int) $bucket->sum('delivered') : null;
            }

            $groups[$group] = ['label' => self::GROUP_LABELS[$group], 'sent' => $sent, 'delivered' => $delivered, 'failed' => $failed];
        }

        $totals = $this->messaging->totals($period);

        return [
            'labels' => array_column($skeleton, 'label'),
            'groups' => $groups,
            'unit' => $period->bucketUnit(),
            'delivery_started_on' => $deliveryStart !== null && $deliveryStart > $period->dateFrom() ? $deliveryStart : null,
            'delivery_tracked' => $deliveryStart !== null,
            'stats' => [
                'success_rate' => $totals['total'] > 0 ? round(($totals['total'] - $totals['failed']) / $totals['total'] * 100, 1) : null,
                'failed' => $totals['failed'],
                'sent' => $totals['sent'],
                'total' => $totals['total'],
            ],
            'empty' => $keys === [] || $totals['total'] === 0,
        ];
    }

    /** @return array<string, mixed> */
    private function aiChart(AnalyticsPeriod $period): array
    {
        $filled = AnalyticsBuckets::fill($period, $this->ai->series($period), ['success', 'failed', 'tokens']);

        return [
            'labels' => $filled['labels'],
            'success' => $filled['series']['success'],
            'failed' => $filled['series']['failed'],
            'tokens' => $filled['series']['tokens'],
            'empty' => $filled['labels'] === [] || array_sum($filled['series']['success']) + array_sum($filled['series']['failed']) === 0,
        ];
    }
}
