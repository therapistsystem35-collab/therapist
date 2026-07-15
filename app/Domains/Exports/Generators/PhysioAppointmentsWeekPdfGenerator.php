<?php

declare(strict_types=1);

namespace App\Domains\Exports\Generators;

use App\Domains\Appointments\Actions\ExportAppointmentsWeekPdfAction;
use App\Domains\Exports\DTO\GeneratedExportBinary;
use App\Domains\Exports\Enums\ExportKind;
use App\Domains\Exports\Interface\Generators\ExportGeneratorInterface;
use App\Domains\Exports\Models\GeneratedExport;
use Carbon\Carbon;

final class PhysioAppointmentsWeekPdfGenerator implements ExportGeneratorInterface
{
    public function __construct(
        private readonly ExportAppointmentsWeekPdfAction $action,
    ) {}

    public function kind(): ExportKind
    {
        return ExportKind::PhysioAppointmentsWeekPdf;
    }

    public function generate(GeneratedExport $export): GeneratedExportBinary
    {
        $payload = $export->payload ?? [];

        return $this->action->execute(
            therapistId: (int) ($payload['therapistId'] ?? 0),
            therapistName: (string) ($payload['therapistName'] ?? ''),
            weekStart: $this->resolveWeekStart($payload),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveWeekStart(array $payload): Carbon
    {
        if (! empty($payload['weekStart'])) {
            return Carbon::parse((string) $payload['weekStart']);
        }

        return Carbon::create(
            (int) ($payload['year'] ?? now()->year),
            (int) ($payload['month'] ?? now()->month),
            (int) ($payload['day'] ?? now()->day),
        );
    }
}
