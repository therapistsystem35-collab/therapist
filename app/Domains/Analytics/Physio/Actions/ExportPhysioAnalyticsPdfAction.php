<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Actions;

use App\Core\Export\ExportBinary;
use App\Core\Export\ExportLogoHelper;
use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Services\AnalyticsService;
use App\Domains\Analytics\Physio\Support\PhysioAnalyticsMetricGate as MetricGate;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

final class ExportPhysioAnalyticsPdfAction
{
    public function __construct(
        private readonly AnalyticsService $analyticsService,
        private readonly MetricGate $metricGate,
    ) {}

    /**
     * Metrics the therapist's plan does not grant are null (never computed),
     * and the PDF / Excel renderers omit their sections entirely.
     * Booked vs completed has no plan gate, matching the Analysis page.
     *
     * @return array<string, mixed>
     */
    public function buildExportData(AnalyticsFilterData $filter): array
    {
        $access = $this->metricGate->access($filter->therapistId);
        $service = $this->analyticsService;
        $when = static fn (string $key, callable $compute): mixed => ($access[$key] ?? false) ? $compute() : null;

        return [
            'from' => $filter->from,
            'to' => $filter->to,
            'statCards' => $when(MetricGate::STAT_CARDS, fn (): array => $service->getStatCards($filter)),
            'bookedVsCompleted' => $service->getBookedVsCompleted($filter),
            'appointmentStatus' => $when(MetricGate::SESSION_STATUS_BREAKDOWN, fn (): array => $service->getAppointmentStatusBreakdown($filter)),
            'casesOpenedVsClosed' => $when(MetricGate::CASE_OPENED_CLOSED, fn (): array => $service->getCasesOpenedVsClosed($filter)),
            'bodyAreas' => $when(MetricGate::CASE_BODY_AREAS, fn (): array => $service->getBodyAreas($filter)),
            'caseSeverity' => $when(MetricGate::CASE_SEVERITY, fn (): array => $service->getCaseSeverity($filter)),
            'caseCompletionRate' => $when(MetricGate::CASE_COMPLETION_RATE, fn (): array => $service->getCaseCompletionRate($filter)),
            'busiestDays' => $when(MetricGate::SESSION_BUSIEST_DAYS, fn (): array => $service->getBusiestDays($filter)),
            'peakHours' => $when(MetricGate::SESSION_PEAK_HOURS, fn (): array => $service->getPeakHours($filter)),
            'inactivePatients' => $when(MetricGate::INACTIVE_PATIENTS_LIST, fn (): array => $service->getInactivePatientsForExport($filter)),
        ];
    }

    public function execute(
        AnalyticsFilterData $filter,
        string $therapistName,
        string $period,
        string $dateFrom,
        string $dateTo,
    ): ExportBinary {
        $data = $this->buildExportData($filter);

        $pdf = Pdf::loadView('exports.analytics-report', [
            'data' => $data,
            'therapistName' => $therapistName,
            'generatedAt' => Carbon::now()->format('M d, Y'),
            'statCards' => $data['statCards'],
            'bookedVsCompleted' => $data['bookedVsCompleted'],
            'appointmentStatus' => $data['appointmentStatus'],
            'casesOpenedVsClosed' => $data['casesOpenedVsClosed'],
            'bodyAreas' => $data['bodyAreas'],
            'caseSeverity' => $data['caseSeverity'],
            'caseCompletionRate' => $data['caseCompletionRate'],
            'busiestDays' => $data['busiestDays'],
            'peakHours' => $data['peakHours'],
            'inactivePatients' => $data['inactivePatients'] !== null ? ($data['inactivePatients']['patients'] ?? []) : null,
            'logoDataUri' => ExportLogoHelper::logoDataUri(),
        ])->setPaper('a4', 'portrait');

        return new ExportBinary(
            contents: $pdf->output(),
            fileName: $this->filename($period, $dateFrom, $dateTo, 'pdf'),
            mimeType: 'application/pdf',
        );
    }

    public function filename(string $period, string $dateFrom, string $dateTo, string $extension): string
    {
        $dateStamp = Carbon::now()->format('Y-m-d');

        if (! blank($dateFrom) && ! blank($dateTo)) {
            return "theralink-analytics-{$dateFrom}-to-{$dateTo}.{$extension}";
        }

        return "theralink-analytics-{$period}-{$dateStamp}.{$extension}";
    }
}
