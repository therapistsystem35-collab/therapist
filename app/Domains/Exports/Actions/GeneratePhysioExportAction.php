<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Core\Export\ExportBinary;
use App\Core\Export\ResolvesPeriodDateRange;
use App\Core\Support\EncryptedId;
use App\Domains\Analytics\Physio\Actions\ExportPhysioAnalyticsExcelAction;
use App\Domains\Analytics\Physio\Actions\ExportPhysioAnalyticsPdfAction;
use App\Domains\Analytics\Physio\Actions\ExportPhysioUnbookedPatientsExcelAction;
use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Appointments\Actions\ExportAppointmentsDayPdfAction;
use App\Domains\Appointments\Actions\ExportAppointmentsMonthPdfAction;
use App\Domains\Appointments\Actions\ExportAppointmentsWeekPdfAction;
use App\Domains\Exercises\Actions\ExportExerciseProgramAction;
use App\Domains\Exercises\Enums\ExerciseProgramScope;
use App\Domains\Exports\Enums\PhysioExportType;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Exports\Support\SharedExportLifecycle;
use App\Domains\Finance\Actions\ExportIncomeStatementAction;
use App\Domains\Finance\Services\TransactionService;
use App\Domains\Injuries\Actions\ExportIcfChartAction;
use App\Domains\Injuries\Models\IcfChart;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Patients\Actions\ExportCaseReportAction;
use App\Domains\Patients\Actions\ExportPatientRecordAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Storage\Support\R2PathBuilder;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use RuntimeException;

/**
 * Generates a single physio export file and uploads it to R2.
 * Assumes the caller (the queued job) handles failure status/notification.
 */
final class GeneratePhysioExportAction
{
    public function __construct(
        private readonly ExportPhysioAnalyticsPdfAction $analyticsPdfAction,
        private readonly ExportPhysioAnalyticsExcelAction $analyticsXlsxAction,
        private readonly ExportPhysioUnbookedPatientsExcelAction $inactivePatientsAction,
        private readonly ExportPatientRecordAction $patientRecordAction,
        private readonly ExportCaseReportAction $caseReportAction,
        private readonly ExportIncomeStatementAction $incomeStatementAction,
        private readonly ExportAppointmentsDayPdfAction $appointmentsDayAction,
        private readonly ExportAppointmentsWeekPdfAction $appointmentsWeekAction,
        private readonly ExportAppointmentsMonthPdfAction $appointmentsMonthAction,
        private readonly ExportExerciseProgramAction $exerciseProgramAction,
        private readonly ExportIcfChartAction $icfChartAction,
        private readonly TransactionService $transactionService,
        private readonly SharedExportLifecycle $exportLifecycle,
        private readonly PhysioCaseSessionGuard $guard,
    ) {}

    public function execute(PhysioExportRequest $request): void
    {
        $this->exportLifecycle->markGenerating($request);

        $therapistId = (int) $request->therapist_id;
        $therapistName = User::query()->find($therapistId)?->fullName() ?? '';
        $payload = $request->payload ?? [];

        $result = match ($request->export_type) {
            PhysioExportType::AnalyticsPdf => $this->generateAnalyticsPdf($therapistId, $therapistName, $payload),
            PhysioExportType::AnalyticsXlsx => $this->generateAnalyticsXlsx($therapistId, $payload),
            PhysioExportType::UnbookedPatientsXlsx => $this->fromBinary(
                $this->inactivePatientsAction->execute($therapistId),
            ),
            PhysioExportType::PatientRecordPdf => $this->generatePatientRecord($therapistId, $payload),
            PhysioExportType::CaseReportPdf => $this->generateCaseReport($therapistId, $payload),
            PhysioExportType::IncomeStatementPdf => $this->generateIncomeStatement($therapistId, $therapistName, $payload),
            PhysioExportType::AppointmentsDayPdf => $this->generateAppointmentsDay($therapistId, $therapistName, $payload),
            PhysioExportType::AppointmentsWeekPdf => $this->generateAppointmentsWeek($therapistId, $therapistName, $payload),
            PhysioExportType::AppointmentsMonthPdf => $this->generateAppointmentsMonth($therapistId, $therapistName, $payload),
            PhysioExportType::ExerciseProgramPdf => $this->generateExerciseProgram($therapistId, $payload),
            PhysioExportType::IcfChartPdf => $this->generateIcfChart($therapistId, $payload),
        };

        $timestamp = now()->format('Ymd_His');
        $r2Path = R2PathBuilder::physioExportPath(
            $therapistId,
            $request->export_type->value,
            $timestamp,
            $request->export_type->extension(),
        );

        $this->exportLifecycle->completeWithContents($request, $r2Path, $result['contents'], [
            'file_name' => $result['file_name'],
            'mime_type' => $result['mime_type'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{contents: string, file_name: string, mime_type: string}
     */
    private function generateAnalyticsPdf(int $therapistId, string $therapistName, array $payload): array
    {
        $period = (string) ($payload['period'] ?? 'monthly');
        $dateFrom = (string) ($payload['date_from'] ?? '');
        $dateTo = (string) ($payload['date_to'] ?? '');

        [$from, $to] = ResolvesPeriodDateRange::resolve($period, $dateFrom, $dateTo);

        $binary = $this->analyticsPdfAction->execute(
            new AnalyticsFilterData($therapistId, $from, $to),
            $therapistName,
            $period,
            $dateFrom,
            $dateTo,
        );

        return $this->fromBinary($binary);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{contents: string, file_name: string, mime_type: string}
     */
    private function generateAnalyticsXlsx(int $therapistId, array $payload): array
    {
        $period = (string) ($payload['period'] ?? 'monthly');
        $dateFrom = (string) ($payload['date_from'] ?? '');
        $dateTo = (string) ($payload['date_to'] ?? '');

        [$from, $to] = ResolvesPeriodDateRange::resolve($period, $dateFrom, $dateTo);

        $binary = $this->analyticsXlsxAction->execute(
            new AnalyticsFilterData($therapistId, $from, $to),
            $period,
            $dateFrom,
            $dateTo,
        );

        return $this->fromBinary($binary);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{contents: string, file_name: string, mime_type: string}
     */
    private function generatePatientRecord(int $therapistId, array $payload): array
    {
        $patientId = EncryptedId::decode((string) ($payload['patient_id'] ?? ''));
        $this->guard->authorizePatientOwnership($patientId, $therapistId);

        $sections = $this->normalizeSections(
            $payload['sections'] ?? [],
            [
                'personal_info', 'referral', 'medications',
                'medical_history', 'surgical_history',
                'rehabilitation', 'cases', 'notes',
            ],
        );

        $patient = Patient::query()->findOrFail($patientId);
        $pdf = $this->patientRecordAction->execute($patient, $sections);

        return $this->fromPdf(
            $pdf,
            'patient-record-'.$patient->file_no.'-'.now()->format('Y-m-d').'.pdf',
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{contents: string, file_name: string, mime_type: string}
     */
    private function generateCaseReport(int $therapistId, array $payload): array
    {
        $patientId = EncryptedId::decode((string) ($payload['patient_id'] ?? ''));
        $caseId = EncryptedId::decode((string) ($payload['case_id'] ?? ''));
        $this->guard->authorizePatientOwnership($patientId, $therapistId);

        $patient = Patient::query()->findOrFail($patientId);
        $this->guard->authorizeCaseOwnership($caseId, (int) $patient->user_id, $therapistId);

        $sections = $this->normalizeSections(
            $payload['sections'] ?? [],
            ['personal_info', 'referral', 'cases', 'notes'],
        );

        $case = Injury::query()->findOrFail($caseId);
        $pdf = $this->caseReportAction->execute($patient, $case, $sections);

        return $this->fromPdf(
            $pdf,
            'case-report-'.$case->id.'-'.now()->format('Y-m-d').'.pdf',
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{contents: string, file_name: string, mime_type: string}
     */
    private function generateIcfChart(int $therapistId, array $payload): array
    {
        $patientId = EncryptedId::decode((string) ($payload['patient_id'] ?? ''));
        $caseId = EncryptedId::decode((string) ($payload['case_id'] ?? ''));
        $chartId = EncryptedId::decode((string) ($payload['chart_id'] ?? ''));
        $this->guard->authorizePatientOwnership($patientId, $therapistId);

        $patient = Patient::query()->findOrFail($patientId);
        $this->guard->authorizeCaseOwnership($caseId, (int) $patient->user_id, $therapistId);

        $case = Injury::query()->findOrFail($caseId);
        $chart = IcfChart::query()->where('injury_id', $case->id)->findOrFail($chartId);
        $pdf = $this->icfChartAction->execute($patient, $case, $chart);

        return $this->fromPdf(
            $pdf,
            'icf-chart-'.$case->id.'-'.$chart->chart_date->format('Y-m-d').'.pdf',
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{contents: string, file_name: string, mime_type: string}
     */
    private function generateIncomeStatement(int $therapistId, string $therapistName, array $payload): array
    {
        $period = (string) ($payload['period'] ?? 'monthly');
        $dateFrom = (string) ($payload['date_from'] ?? '');
        $dateTo = (string) ($payload['date_to'] ?? '');
        $currency = (string) ($payload['currency'] ?? 'USD');

        if (! in_array($currency, ['USD', 'LBP'], true)) {
            throw new RuntimeException('Invalid currency for income statement export.');
        }

        [$from, $to] = ResolvesPeriodDateRange::resolve($period, $dateFrom, $dateTo);
        $bucket = ResolvesPeriodDateRange::incomeStatementBucket($from, $to, $period, $dateFrom, $dateTo);
        $lbpRate = (float) ($payload['lbp_rate'] ?? 90000.0);

        $statement = $this->transactionService->getStatementForPeriod($therapistId, $from, $to, $bucket);

        $pdf = $this->incomeStatementAction->execute(
            statement: $statement,
            from: $from,
            to: $to,
            therapistName: $therapistName,
            currency: $currency,
            lbpRate: $lbpRate,
        );

        return $this->fromPdf(
            $pdf,
            'income-statement-'.$from->format('Y-m-d').'-to-'.$to->format('Y-m-d').'.pdf',
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{contents: string, file_name: string, mime_type: string}
     */
    /**
     * @param  array<string, mixed>  $payload
     * @return array{contents: string, file_name: string, mime_type: string}
     */
    private function generateAppointmentsDay(int $therapistId, string $therapistName, array $payload): array
    {
        $date = Carbon::create(
            (int) ($payload['year'] ?? now()->year),
            (int) ($payload['month'] ?? now()->month),
            (int) ($payload['day'] ?? now()->day),
        );

        return $this->fromBinary($this->appointmentsDayAction->execute($therapistId, $therapistName, $date));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{contents: string, file_name: string, mime_type: string}
     */
    private function generateAppointmentsWeek(int $therapistId, string $therapistName, array $payload): array
    {
        $weekStart = Carbon::create(
            (int) ($payload['year'] ?? now()->year),
            (int) ($payload['month'] ?? now()->month),
            (int) ($payload['day'] ?? now()->day),
        );

        return $this->fromBinary($this->appointmentsWeekAction->execute($therapistId, $therapistName, $weekStart));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{contents: string, file_name: string, mime_type: string}
     */
    private function generateAppointmentsMonth(int $therapistId, string $therapistName, array $payload): array
    {
        $monthAnchor = Carbon::create(
            (int) ($payload['year'] ?? now()->year),
            (int) ($payload['month'] ?? now()->month),
            1,
        );

        return $this->fromBinary($this->appointmentsMonthAction->execute($therapistId, $therapistName, $monthAnchor));
    }

    private function generateExerciseProgram(int $therapistId, array $payload): array
    {
        $patientId = (int) ($payload['patient_id'] ?? 0);
        $caseId = (int) ($payload['case_id'] ?? 0);
        $sessionId = (int) ($payload['session_id'] ?? 0);

        $document = $this->exerciseProgramAction->execute(
            $therapistId,
            $patientId,
            $caseId,
            $sessionId,
            ExerciseProgramScope::fromPayload($payload['scope'] ?? null),
        );

        return $this->fromPdf($document->contents, $document->fileName);
    }

    /**
     * @param  list<mixed>  $requested
     * @param  list<string>  $allowed
     * @return list<string>
     */
    private function normalizeSections(array $requested, array $allowed): array
    {
        $filtered = array_values(array_filter(
            $requested,
            static fn (mixed $section): bool => is_string($section) && $section !== '',
        ));

        return array_values(array_intersect($filtered, $allowed));
    }

    /**
     * @return array{contents: string, file_name: string, mime_type: string}
     */
    private function fromBinary(ExportBinary $binary): array
    {
        return [
            'contents' => $binary->contents,
            'file_name' => $binary->fileName,
            'mime_type' => $binary->mimeType,
        ];
    }

    /**
     * @return array{contents: string, file_name: string, mime_type: string}
     */
    private function fromPdf(string $pdf, string $fileName): array
    {
        return [
            'contents' => $pdf,
            'file_name' => $fileName,
            'mime_type' => 'application/pdf',
        ];
    }
}
