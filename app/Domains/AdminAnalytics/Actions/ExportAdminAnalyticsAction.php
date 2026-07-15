<?php

declare(strict_types=1);

namespace App\Domains\AdminAnalytics\Actions;

use App\Core\Export\SpreadsheetFormulaGuard;
use App\Domains\AdminAnalytics\DTO\AdminAnalyticsExportData;
use App\Domains\AdminAnalytics\Interface\Services\IAdminAnalyticsService;
use App\Domains\Exports\DTO\GeneratedExportBinary;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use Carbon\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExportAdminAnalyticsAction
{
    public function __construct(
        private readonly IAdminAnalyticsService $adminAnalyticsService,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function generate(AdminAnalyticsExportData $data): GeneratedExportBinary
    {
        $rows = $this->buildRowsForData($data);

        $this->auditLogService->log(
            'admin.analytics_exported',
            null,
            $data->adminUserId,
            [],
            [
                'period' => $data->period,
                'from' => $data->filter->from->toDateString(),
                'to' => $data->filter->to->toDateString(),
                'format' => 'csv',
            ],
            'admin_analytics',
            null,
        );

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('Unable to create temporary CSV buffer.');
        }

        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }

        rewind($handle);
        $contents = stream_get_contents($handle) ?: '';
        fclose($handle);

        return new GeneratedExportBinary(
            contents: $contents,
            fileName: $this->filename($data),
            mimeType: 'text/csv; charset=UTF-8',
        );
    }

    public function execute(AdminAnalyticsExportData $data): StreamedResponse
    {
        $binary = $this->generate($data);

        return response()->streamDownload(
            static function () use ($binary): void {
                echo $binary->contents;
            },
            $binary->fileName,
            ['Content-Type' => $binary->mimeType],
        );
    }

    /**
     * @return list<list<string|int|float>>
     */
    private function buildRowsForData(AdminAnalyticsExportData $data): array
    {
        $summary = $this->adminAnalyticsService->getSummary($data->filter)->toArray();
        $therapistGrowth = $this->adminAnalyticsService->getTherapistGrowth($data->filter)->toChartArray();
        $patientGrowth = $this->adminAnalyticsService->getPatientGrowth($data->filter)->toChartArray();
        $subscriptionBreakdown = $this->adminAnalyticsService->getSubscriptionBreakdown()->toChartArray();
        $therapistLimits = array_map(
            static fn ($row): array => $row->toArray(),
            $this->adminAnalyticsService->getTherapistLimits(50),
        );
        $storage = $this->adminAnalyticsService->getStorageOverview();

        return $this->buildRows(
            $data,
            $summary,
            $therapistGrowth,
            $patientGrowth,
            $subscriptionBreakdown,
            $therapistLimits,
            $storage,
        );
    }

    /**
     * @param  array<string, mixed>  $summary
     * @param  array<string, mixed>  $therapistGrowth
     * @param  array<string, mixed>  $patientGrowth
     * @param  array<string, mixed>  $subscriptionBreakdown
     * @param  list<array<string, mixed>>  $therapistLimits
     * @param  array<string, mixed>  $storage
     * @return list<list<string|int|float>>
     */
    private function buildRows(
        AdminAnalyticsExportData $data,
        array $summary,
        array $therapistGrowth,
        array $patientGrowth,
        array $subscriptionBreakdown,
        array $therapistLimits,
        array $storage,
    ): array {
        $periodLabel = blank($data->dateFrom) || blank($data->dateTo)
            ? $data->period
            : $data->dateFrom.' to '.$data->dateTo;

        $rows = [
            ['Section', 'Metric', 'Value'],
            ['Meta', 'Generated at', Carbon::now()->toDateTimeString()],
            ['Meta', 'Period', $periodLabel],
            ['Meta', 'From', $data->filter->from->toDateString()],
            ['Meta', 'To', $data->filter->to->toDateString()],
            ['Summary', 'New therapists', (int) ($summary['new_therapists'] ?? 0)],
            ['Summary', 'New therapists trend', (string) ($summary['new_therapists_trend'] ?? '')],
            ['Summary', 'New patients', (int) ($summary['new_patients'] ?? 0)],
            ['Summary', 'New patients trend', (string) ($summary['new_patients_trend'] ?? '')],
            ['Summary', 'Subscriptions expiring soon', (int) ($summary['subscriptions_expiring_soon'] ?? 0)],
            ['Summary', 'Storage at limit', (int) ($summary['storage_at_limit'] ?? 0)],
            ['Summary', 'Storage near limit', (int) ($summary['storage_near_limit'] ?? 0)],
            ['Summary', 'Total storage used bytes', (int) ($storage['total_used_bytes'] ?? 0)],
        ];

        if ($therapistGrowth['has_data'] ?? false) {
            foreach (($therapistGrowth['labels'] ?? []) as $index => $label) {
                $rows[] = [
                    'Therapist growth',
                    SpreadsheetFormulaGuard::sanitize((string) $label),
                    (int) ($therapistGrowth['counts'][$index] ?? 0),
                ];
            }
        }

        if ($patientGrowth['has_data'] ?? false) {
            foreach (($patientGrowth['labels'] ?? []) as $index => $label) {
                $rows[] = [
                    'Patient growth',
                    SpreadsheetFormulaGuard::sanitize((string) $label),
                    (int) ($patientGrowth['counts'][$index] ?? 0),
                ];
            }
        }

        foreach (($subscriptionBreakdown['status']['legend'] ?? []) as $segment) {
            $rows[] = [
                'Subscription status',
                SpreadsheetFormulaGuard::sanitize((string) ($segment['label'] ?? '')),
                (int) ($segment['value'] ?? 0),
            ];
        }

        foreach ($therapistLimits as $limitRow) {
            $rows[] = [
                'Therapist limit',
                SpreadsheetFormulaGuard::sanitize((string) ($limitRow['name'] ?? '')),
                SpreadsheetFormulaGuard::sanitize((string) ($limitRow['limit_type_label'] ?? '')),
                SpreadsheetFormulaGuard::sanitize((string) ($limitRow['storage_label'] ?? '')),
                SpreadsheetFormulaGuard::sanitize((string) ($limitRow['subscription_ends_at'] ?? '—')),
            ];
        }

        return SpreadsheetFormulaGuard::sanitizeRows($rows, [1, 2, 3, 4]);
    }

    private function filename(AdminAnalyticsExportData $data): string
    {
        $dateStamp = Carbon::now()->format('Y-m-d');

        if (! blank($data->dateFrom) && ! blank($data->dateTo)) {
            return "theralink-admin-analytics-{$data->dateFrom}-to-{$data->dateTo}.csv";
        }

        return "theralink-admin-analytics-{$data->period}-{$dateStamp}.csv";
    }
}
