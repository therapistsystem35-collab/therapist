<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Export\ExportBinary;
use App\Core\Export\SpreadsheetFormulaGuard;
use App\Domains\Analytics\Admin\DTO\AdminAnalyticsExportData;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use Carbon\Carbon;

final class ExportAdminAnalyticsAction
{
    public function __construct(
        private readonly AdminAnalyticsService $analytics,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function generate(AdminAnalyticsExportData $data): ExportBinary
    {
        $overview = $this->analytics->getOverview($data->filter);
        $rows = [
            ['Section', 'Metric', 'Value', 'Currency', 'Change'],
            ['Meta', 'Generated at', Carbon::now()->toDateTimeString(), '', ''],
            ['Meta', 'Period start', $data->filter->from->setTimezone($data->filter->timezone)->toDateString(), '', ''],
            ['Meta', 'Period end (exclusive)', $data->filter->to->setTimezone($data->filter->timezone)->toDateString(), '', ''],
            ['Meta', 'Current plan filter', $data->planId ?? 'All', '', ''],
            ['Meta', 'Therapist filter', $data->therapistId ?? 'All', '', ''],
        ];

        foreach (array_merge($overview['current_state'] ?? [], $overview['events'] ?? []) as $card) {
            $rows[] = [
                'Overview',
                (string) $card['label'],
                $card['value'] ?? '',
                '',
                (string) ($card['change']['label'] ?? 'Current'),
            ];
        }

        foreach ($overview['revenue'] ?? [] as $revenue) {
            $rows[] = ['Revenue', 'Gross paid revenue', $revenue['amount'], $revenue['currency'], (string) ($revenue['change']['label'] ?? '')];
            $rows[] = ['Revenue', 'Average revenue per paying therapist', $revenue['average_per_paying_therapist'], $revenue['currency'], ''];
        }

        foreach ($overview['refunds'] ?? [] as $refund) {
            $rows[] = ['Revenue', 'Refunded', $refund['amount'], $refund['currency'], ''];
        }

        $this->auditLogService->log(
            'admin.analytics_exported',
            null,
            $data->adminUserId,
            [],
            [
                'preset' => $data->period,
                'from' => $data->filter->from->toIso8601String(),
                'to' => $data->filter->to->toIso8601String(),
                'compare' => $data->compare,
                'plan_id' => $data->planId,
                'therapist_id' => $data->therapistId,
                'format' => 'csv',
            ],
            'admin_analytics',
            null,
        );

        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            throw new \RuntimeException('Unable to create temporary CSV buffer.');
        }

        foreach (SpreadsheetFormulaGuard::sanitizeRows($rows, [1, 2, 3, 4]) as $row) {
            fputcsv($handle, $row);
        }

        rewind($handle);
        $contents = stream_get_contents($handle) ?: '';
        fclose($handle);

        return new ExportBinary(
            contents: $contents,
            fileName: 'theralink-admin-analytics-'.$data->period.'-'.Carbon::now()->format('Y-m-d').'.csv',
            mimeType: 'text/csv; charset=UTF-8',
        );
    }
}
