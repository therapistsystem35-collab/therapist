<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Actions;

use App\Core\Audit\Enums\AuditAction;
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
        $rows = [
            ['Section', 'Metric', 'Value', 'Currency', 'Change'],
            ['Meta', 'Generated at', Carbon::now()->toDateTimeString(), '', ''],
            ['Meta', 'Period start', $data->filter->dateFrom(), '', ''],
            ['Meta', 'Period end (exclusive)', $data->filter->dateTo(), '', ''],
            ['Meta', 'Compared with previous period', $data->filter->compare ? 'Yes' : 'No', '', ''],
            ['Meta', 'Current plan filter', $data->planId ?? 'All', '', ''],
            ['Meta', 'Therapist filter', $data->therapistId ?? 'All', '', ''],
        ];

        // One block per KPI row and per chart, each with its own header row.
        foreach ($this->analytics->exportBlocks($data->filter) as $block) {
            $rows[] = [];
            $rows[] = [(string) $block['title']];
            $rows[] = $block['header'];

            foreach ($block['rows'] as $row) {
                $rows[] = array_map(static fn (mixed $cell): mixed => $cell ?? '', $row);
            }
        }

        $this->auditLogService->log(
            AuditAction::AdminAnalyticsExported,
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

        foreach (SpreadsheetFormulaGuard::sanitizeRows($rows, range(0, 12)) as $row) {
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
