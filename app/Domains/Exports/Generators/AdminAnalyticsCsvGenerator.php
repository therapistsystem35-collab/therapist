<?php

declare(strict_types=1);

namespace App\Domains\Exports\Generators;

use App\Domains\AdminAnalytics\Actions\ExportAdminAnalyticsAction;
use App\Domains\AdminAnalytics\DTO\AdminAnalyticsExportData;
use App\Domains\AdminAnalytics\Interface\Services\IAdminAnalyticsService;
use App\Domains\Exports\DTO\GeneratedExportBinary;
use App\Domains\Exports\Enums\ExportKind;
use App\Domains\Exports\Interface\Generators\ExportGeneratorInterface;
use App\Domains\Exports\Models\GeneratedExport;

final class AdminAnalyticsCsvGenerator implements ExportGeneratorInterface
{
    public function __construct(
        private readonly ExportAdminAnalyticsAction $action,
        private readonly IAdminAnalyticsService $adminAnalyticsService,
    ) {}

    public function kind(): ExportKind
    {
        return ExportKind::AdminAnalyticsCsv;
    }

    public function generate(GeneratedExport $export): GeneratedExportBinary
    {
        $payload = $export->payload ?? [];

        $filter = $this->adminAnalyticsService->buildFilter(
            (string) ($payload['period'] ?? 'monthly'),
            (string) ($payload['dateFrom'] ?? ''),
            (string) ($payload['dateTo'] ?? ''),
        );

        return $this->action->generate(new AdminAnalyticsExportData(
            adminUserId: (int) ($payload['adminUserId'] ?? $export->user_id),
            filter: $filter,
            period: (string) ($payload['period'] ?? 'monthly'),
            dateFrom: (string) ($payload['dateFrom'] ?? ''),
            dateTo: (string) ($payload['dateTo'] ?? ''),
        ));
    }
}
