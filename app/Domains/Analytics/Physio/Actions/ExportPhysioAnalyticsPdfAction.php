<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Actions;

use App\Core\Export\ExportBinary;
use App\Core\Export\ExportLogoHelper;
use App\Core\Pdf\PdfRenderer;
use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Services\AnalyticsService;
use App\Domains\Analytics\Physio\Support\AnalyticsReportPrintProps;
use App\Domains\Analytics\Physio\Support\PhysioAnalyticsMetricGate as MetricGate;
use Carbon\Carbon;

final class ExportPhysioAnalyticsPdfAction
{
    /**
     * The export contract: every plan-gated metric, and the payload keys it
     * produces. A metric on the page but missing here is a metric the
     * therapist can see and cannot export, which is the bug this map exists
     * to prevent — PhysioAnalyticsExportCoverageTest asserts the two sides
     * stay in step, so a new gate key fails the suite until it is exported.
     *
     * Appointments by status is absent on purpose: it has no gate and is
     * always exported.
     *
     * @var array<string, list<string>>
     */
    public const array METRIC_PAYLOAD_KEYS = [
        MetricGate::STAT_CARDS => ['statCards'],
        MetricGate::CASE_OPENED_CLOSED => ['casesOpenedVsClosed'],
        MetricGate::CASE_COMPLETION_RATE => ['caseCompletionRate'],
        MetricGate::SESSION_BUSIEST_DAYS => ['busiestDays'],
        MetricGate::SESSION_PEAK_HOURS => ['peakHours'],
        MetricGate::UNBOOKED_PATIENTS_LIST => ['unbookedPatients'],
        MetricGate::EXERCISE_USAGE => ['exerciseUsage'],
        MetricGate::CASE_BODY_AREAS => ['bodyAreas'],
        MetricGate::REMINDERS_SENT => ['remindersSentStat', 'remindersSent'],
        MetricGate::NO_SHOW_BY_SLOT => ['noShowBySlot'],
        MetricGate::BOOKING_LEAD_TIME => ['bookingLeadTime'],
        MetricGate::CLINICAL_PAIN_CHANGE => ['clinicalPainChange'],
    ];

    public function __construct(
        private readonly AnalyticsService $analyticsService,
        private readonly MetricGate $metricGate,
        private readonly PdfRenderer $pdfRenderer,
    ) {}

    /**
     * Metrics the therapist's plan does not grant are null (never computed),
     * and the PDF / Excel renderers omit their sections entirely.
     * Appointments by status has no plan gate, matching the Analysis page.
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
            'appointmentsByStatus' => $service->getAppointmentsByStatus($filter),
            'casesOpenedVsClosed' => $when(MetricGate::CASE_OPENED_CLOSED, fn (): array => $service->getCasesOpenedVsClosed($filter)),
            'caseCompletionRate' => $when(MetricGate::CASE_COMPLETION_RATE, fn (): array => $service->getCaseCompletionRate($filter)),
            'busiestDays' => $when(MetricGate::SESSION_BUSIEST_DAYS, fn (): array => $service->getBusiestDays($filter)),
            'peakHours' => $when(MetricGate::SESSION_PEAK_HOURS, fn (): array => $service->getPeakHours($filter)),
            'unbookedPatients' => $when(MetricGate::UNBOOKED_PATIENTS_LIST, fn (): array => $service->getUnbookedPatientsForExport($filter)),
            'exerciseUsage' => $when(MetricGate::EXERCISE_USAGE, fn (): array => $service->getExerciseUsage($filter)),
            'bodyAreas' => $when(MetricGate::CASE_BODY_AREAS, fn (): array => $service->getBodyAreas($filter)),
            'remindersSentStat' => $when(MetricGate::REMINDERS_SENT, fn (): array => $service->getRemindersSentStat($filter)),
            'remindersSent' => $when(MetricGate::REMINDERS_SENT, fn (): array => $service->getRemindersSentSeries($filter)),
            'noShowBySlot' => $when(MetricGate::NO_SHOW_BY_SLOT, fn (): array => $service->getNoShowBySlot($filter)),
            'bookingLeadTime' => $when(MetricGate::BOOKING_LEAD_TIME, fn (): array => $service->getBookingLeadTime($filter)),
            'clinicalPainChange' => $when(MetricGate::CLINICAL_PAIN_CHANGE, fn (): array => $service->getClinicalPainChange($filter)),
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
        $generatedAt = Carbon::now()->format('M d, Y');

        return $this->pdfRenderer->binary('analytics-report', [
            'logo' => ExportLogoHelper::logoDataUri(),
            'therapistName' => $therapistName,
            'period' => $data['from']->format('M d, Y').' – '.$data['to']->format('M d, Y'),
            'generatedAt' => $generatedAt,
            'footer' => __('print.analytics.footer', ['date' => $generatedAt], 'en'),
            ...AnalyticsReportPrintProps::from($data),
        ], $this->filename($period, $dateFrom, $dateTo, 'pdf'), 'en');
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
