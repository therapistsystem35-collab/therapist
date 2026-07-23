<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Core\Export\ExportResponse;
use App\Core\Export\ResolvesPeriodDateRange;
use App\Core\Support\EncryptedId;
use App\Domains\Analytics\Actions\ExportPhysioAnalyticsExcelAction;
use App\Domains\Analytics\Actions\ExportPhysioAnalyticsPdfAction;
use App\Domains\Analytics\Actions\ExportPhysioInactivePatientsExcelAction;
use App\Domains\Analytics\DTO\AnalyticsFilterData;
use App\Domains\Appointments\Actions\ExportAppointmentsDayPdfAction;
use App\Domains\Appointments\Actions\ExportAppointmentsMonthPdfAction;
use App\Domains\Appointments\Actions\ExportAppointmentsWeekPdfAction;
use App\Domains\Finance\Actions\ExportIncomeStatementAction;
use App\Domains\Finance\Interface\Services\ITransactionService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Actions\ExportCaseReportAction;
use App\Domains\Patients\Actions\ExportPatientRecordAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Interface\Services\IFeatureAccessService;
use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PhysioExportController extends Controller
{
    use AuthorizesRequests;

    public function analyticsPdf(
        Request $request,
        ExportPhysioAnalyticsPdfAction $action,
    ): StreamedResponse {
        $this->authorizePhysioAnalytics();

        $period = (string) $request->query('period', 'monthly');
        $dateFrom = (string) $request->query('date_from', '');
        $dateTo = (string) $request->query('date_to', '');

        [$from, $to] = ResolvesPeriodDateRange::resolve($period, $dateFrom, $dateTo);
        $therapistId = (int) auth()->id();

        $binary = $action->execute(
            new AnalyticsFilterData($therapistId, $from, $to),
            auth()->user()?->fullName() ?? '',
            $period,
            $dateFrom,
            $dateTo,
        );

        return ExportResponse::stream($binary);
    }

    public function analyticsXlsx(
        Request $request,
        ExportPhysioAnalyticsExcelAction $action,
    ): StreamedResponse {
        $this->authorizePhysioAnalytics();

        $period = (string) $request->query('period', 'monthly');
        $dateFrom = (string) $request->query('date_from', '');
        $dateTo = (string) $request->query('date_to', '');

        [$from, $to] = ResolvesPeriodDateRange::resolve($period, $dateFrom, $dateTo);
        $therapistId = (int) auth()->id();

        $binary = $action->execute(
            new AnalyticsFilterData($therapistId, $from, $to),
            $period,
            $dateFrom,
            $dateTo,
        );

        return ExportResponse::stream($binary);
    }

    public function inactivePatients(
        ExportPhysioInactivePatientsExcelAction $action,
    ): StreamedResponse {
        $this->authorizePhysioAnalytics();

        return ExportResponse::stream($action->execute((int) auth()->id()));
    }

    public function patientRecord(
        Request $request,
        ExportPatientRecordAction $action,
    ): StreamedResponse {
        $this->authorizeTherapistProfile();

        $patientId = EncryptedId::decode((string) $request->query('patient_id'));
        $this->authorizePatientOwnership($patientId);

        $allowed = [
            'personal_info', 'referral', 'medications',
            'medical_history', 'surgical_history',
            'rehabilitation', 'cases', 'notes',
        ];

        /** @var list<string> $requested */
        $requested = array_values(array_filter(
            (array) $request->query('sections', []),
            static fn (mixed $section): bool => is_string($section) && $section !== '',
        ));

        $sections = array_values(array_intersect($requested, $allowed));

        $patient = Patient::query()->findOrFail($patientId);
        $pdf = $action->execute($patient, $sections);

        return ExportResponse::streamPdf(
            $pdf,
            'patient-record-'.$patient->file_no.'-'.now()->format('Y-m-d').'.pdf',
        );
    }

    public function caseReport(
        Request $request,
        ExportCaseReportAction $action,
    ): StreamedResponse {
        $this->authorizeTherapistProfile();

        $patientId = EncryptedId::decode((string) $request->query('patient_id'));
        $caseId = EncryptedId::decode((string) $request->query('case_id'));
        $this->authorizePatientOwnership($patientId);

        $patient = Patient::query()->findOrFail($patientId);
        $this->authorizeCaseBelongsToPatient($caseId, (int) $patient->user_id);

        $allowed = ['personal_info', 'referral', 'cases', 'notes'];

        /** @var list<string> $requested */
        $requested = array_values(array_filter(
            (array) $request->query('sections', []),
            static fn (mixed $section): bool => is_string($section) && $section !== '',
        ));

        $sections = array_values(array_intersect($requested, $allowed));

        $case = Injury::query()->findOrFail($caseId);
        $pdf = $action->execute($patient, $case, $sections);

        return ExportResponse::streamPdf(
            $pdf,
            'case-report-'.$case->id.'-'.now()->format('Y-m-d').'.pdf',
        );
    }

    public function incomeStatement(
        Request $request,
        ExportIncomeStatementAction $exportAction,
        ITransactionService $transactionService,
    ): StreamedResponse {
        $this->authorizeTherapistProfile();

        $period = (string) $request->query('period', 'monthly');
        $dateFrom = (string) $request->query('date_from', '');
        $dateTo = (string) $request->query('date_to', '');
        $currency = (string) $request->query('currency', 'USD');

        if (! in_array($currency, ['USD', 'LBP'], true)) {
            abort(422);
        }

        [$from, $to] = ResolvesPeriodDateRange::resolve($period, $dateFrom, $dateTo);
        $therapistId = (int) auth()->id();
        $bucket = ResolvesPeriodDateRange::incomeStatementBucket($from, $to, $period, $dateFrom, $dateTo);
        $lbpRate = (float) (auth()->user()?->therapistProfile?->lbp_rate ?? 90000.0);

        $statement = $transactionService->getStatementForPeriod($therapistId, $from, $to, $bucket);

        $pdf = $exportAction->execute(
            statement: $statement,
            from: $from,
            to: $to,
            therapistName: auth()->user()?->fullName() ?? '',
            currency: $currency,
            lbpRate: $lbpRate,
        );

        return ExportResponse::streamPdf(
            $pdf,
            'income-statement-'.$from->format('Y-m-d').'-to-'.$to->format('Y-m-d').'.pdf',
        );
    }

    public function appointmentsDay(
        Request $request,
        ExportAppointmentsDayPdfAction $action,
    ): StreamedResponse {
        $this->authorizeTherapistProfile();

        $therapistId = (int) auth()->id();
        $date = Carbon::create(
            (int) $request->query('year', now()->year),
            (int) $request->query('month', now()->month),
            (int) $request->query('day', now()->day),
        );

        $binary = $action->execute(
            $therapistId,
            auth()->user()?->fullName() ?? '',
            $date,
        );

        return ExportResponse::stream($binary);
    }

    public function appointmentsWeek(
        Request $request,
        ExportAppointmentsWeekPdfAction $action,
    ): StreamedResponse {
        $this->authorizeTherapistProfile();

        $therapistId = (int) auth()->id();
        $weekStart = Carbon::create(
            (int) $request->query('year', now()->year),
            (int) $request->query('month', now()->month),
            (int) $request->query('day', now()->day),
        );

        $binary = $action->execute(
            $therapistId,
            auth()->user()?->fullName() ?? '',
            $weekStart,
        );

        return ExportResponse::stream($binary);
    }

    public function appointmentsMonth(
        Request $request,
        ExportAppointmentsMonthPdfAction $action,
    ): StreamedResponse {
        $this->authorizeTherapistProfile();

        $therapistId = (int) auth()->id();
        $monthAnchor = Carbon::create(
            (int) $request->query('year', now()->year),
            (int) $request->query('month', now()->month),
            1,
        );

        $binary = $action->execute(
            $therapistId,
            auth()->user()?->fullName() ?? '',
            $monthAnchor,
        );

        return ExportResponse::stream($binary);
    }

    private function authorizePhysioAnalytics(): void
    {
        $this->authorizeTherapistProfile();
        $this->authorize('viewAny', Patient::class);

        $therapistUserId = (int) auth()->id();

        abort_unless(
            app(IFeatureAccessService::class)->analyticsExportsEnabled($therapistUserId),
            403,
        );
    }

    private function authorizeTherapistProfile(): void
    {
        abort_unless(
            auth()->check() && auth()->user()?->therapistProfile !== null,
            403,
        );
    }

    private function authorizePatientOwnership(int $patientId): void
    {
        $therapistUserId = (int) auth()->id();

        abort_unless(
            $therapistUserId !== 0
                && Patient::query()
                    ->where('id', $patientId)
                    ->where('therapist_id', $therapistUserId)
                    ->exists(),
            403,
        );
    }

    private function authorizeCaseBelongsToPatient(int $caseId, int $patientUserId): void
    {
        abort_unless(
            DB::table('injuries')
                ->where('id', $caseId)
                ->where('user_id', $patientUserId)
                ->exists(),
            403,
        );
    }
}
