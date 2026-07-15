<?php

declare(strict_types=1);

namespace App\Domains\Exports\Generators;

use App\Domains\Analytics\Actions\ExportPhysioAnalyticsPdfAction;
use App\Domains\Analytics\DTO\AnalyticsFilterData;
use App\Domains\Exports\DTO\GeneratedExportBinary;
use App\Domains\Exports\Enums\ExportKind;
use App\Domains\Exports\Interface\Generators\ExportGeneratorInterface;
use App\Domains\Exports\Models\GeneratedExport;
use Carbon\Carbon;

final class PhysioAnalyticsPdfGenerator implements ExportGeneratorInterface
{
    public function __construct(
        private readonly ExportPhysioAnalyticsPdfAction $action,
    ) {}

    public function kind(): ExportKind
    {
        return ExportKind::PhysioAnalyticsPdf;
    }

    public function generate(GeneratedExport $export): GeneratedExportBinary
    {
        $payload = $export->payload ?? [];
        $filter = $this->filterFromPayload($payload);

        return $this->action->execute(
            filter: $filter,
            therapistName: (string) ($payload['therapistName'] ?? ''),
            period: (string) ($payload['period'] ?? 'monthly'),
            dateFrom: (string) ($payload['dateFrom'] ?? ''),
            dateTo: (string) ($payload['dateTo'] ?? ''),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function filterFromPayload(array $payload): AnalyticsFilterData
    {
        $from = ! empty($payload['from'])
            ? Carbon::parse((string) $payload['from'])->startOfDay()
            : Carbon::parse((string) ($payload['dateFrom'] ?? now()->toDateString()))->startOfDay();

        $to = ! empty($payload['to'])
            ? Carbon::parse((string) $payload['to'])->endOfDay()
            : Carbon::parse((string) ($payload['dateTo'] ?? now()->toDateString()))->endOfDay();

        return new AnalyticsFilterData(
            (int) ($payload['therapistId'] ?? 0),
            $from,
            $to,
        );
    }
}
