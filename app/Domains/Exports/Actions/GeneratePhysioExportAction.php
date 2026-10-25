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
use App\Domains\Exports\Enums\PhysioExportType;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Exports\Support\SharedExportLifecycle;
use App\Domains\Finance\Actions\ExportIncomeStatementAction;
use App\Domains\Finance\Services\TransactionService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Actions\ExportCaseReportAction;
use App\Domains\Patients\Actions\ExportPatientRecordAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Storage\Support\R2PathBuilder;
use App\Domains\Users\Models\User;
use Barryvdh\DomPDF\PDF as DomPdf;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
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
        private readonly TransactionService $transactionService,
        private readonly SharedExportLifecycle $exportLifecycle,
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
        $this->authorizePatientOwnership($therapistId, $patientId);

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
        $this->authorizePatientOwnership($therapistId, $patientId);

        $patient = Patient::query()->findOrFail($patientId);
        $this->authorizeCaseBelongsToPatient($caseId, (int) $patient->user_id);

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
        );

        return $this->fromPdf($document->pdf, $document->fileName);
    }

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

        $binary = $this->appointmentsDayAction->execute($therapistId, $therapistName, $date);

        return $this->fromBinary($binary);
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

        $binary = $this->appointmentsWeekAction->execute($therapistId, $therapistName, $weekStart);

        return $this->fromBinary($binary);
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

        $binary = $this->appointmentsMonthAction->execute($therapistId, $therapistName, $monthAnchor);

        return $this->fromBinary($binary);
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

    private function authorizePatientOwnership(int $therapistId, int $patientId): void
    {
        $ownsPatient = Patient::query()
            ->where('id', $patientId)
            ->where('therapist_id', $therapistId)
            ->exists();

        if (! $ownsPatient) {
            throw new AuthorizationException('Patient does not belong to this therapist.');
        }
    }

    private function authorizeCaseBelongsToPatient(int $caseId, int $patientUserId): void
    {
        $belongs = DB::table('injuries')
            ->where('id', $caseId)
            ->where('user_id', $patientUserId)
            ->exists();

        if (! $belongs) {
            throw new AuthorizationException('Case does not belong to this patient.');
        }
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
    private function fromPdf(DomPdf $pdf, string $fileName): array
    {
        return [
            'contents' => $pdf->output(),
            'file_name' => $fileName,
            'mime_type' => 'application/pdf',
        ];
    }
}
