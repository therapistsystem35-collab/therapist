<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Actions;

use App\Core\Export\ExportBinary;
use App\Core\Export\ExportLogoHelper;
use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Services\AnalyticsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

final class ExportPhysioAnalyticsPdfAction
{
    public function __construct(
        private readonly AnalyticsService $analyticsService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function buildExportData(AnalyticsFilterData $filter): array
    {
        return [
            'from' => $filter->from,
            'to' => $filter->to,
            'statCards' => $this->analyticsService->getStatCards($filter),
            'bookedVsCompleted' => $this->analyticsService->getBookedVsCompleted($filter),
            'appointmentStatus' => $this->analyticsService->getAppointmentStatusBreakdown($filter),
            'casesOpenedVsClosed' => $this->analyticsService->getCasesOpenedVsClosed($filter),
            'bodyAreas' => $this->analyticsService->getBodyAreas($filter),
            'caseSeverity' => $this->analyticsService->getCaseSeverity($filter),
            'caseCompletionRate' => $this->analyticsService->getCaseCompletionRate($filter),
            'busiestDays' => $this->analyticsService->getBusiestDays($filter),
            'peakHours' => $this->analyticsService->getPeakHours($filter),
            'inactivePatients' => $this->analyticsService->getInactivePatientsForExport($filter),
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
            'inactivePatients' => $data['inactivePatients']['patients'] ?? [],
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
