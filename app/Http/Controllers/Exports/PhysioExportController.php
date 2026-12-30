<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Core\Support\EncryptedId;
use App\Domains\Analytics\Physio\Support\PhysioAnalyticsMetricGate;
use App\Domains\Exercises\Actions\ExportExerciseProgramAction;
use App\Domains\Exercises\Enums\ExerciseProgramScope;
use App\Domains\Exercises\Exceptions\ExerciseProgramTooLargeException;
use App\Domains\Exports\Actions\RequestPhysioExportAction;
use App\Domains\Exports\DTO\RequestPhysioExportData;
use App\Domains\Exports\Enums\PhysioExportType;
use App\Domains\Exports\Exceptions\PhysioExportAlreadyInProgressException;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Injuries\Models\IcfChart;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;

final class PhysioExportController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly RequestPhysioExportAction $requestExportAction,
        private readonly PhysioCaseSessionGuard $guard,
    ) {}

    public function analyticsPdf(Request $request): RedirectResponse|JsonResponse
    {
        $this->authorizePhysioAnalytics();

        return $this->queueExport(
            PhysioExportType::AnalyticsPdf,
            $this->analyticsPayload($request),
        );
    }

    public function analyticsXlsx(Request $request): RedirectResponse|JsonResponse
    {
        $this->authorizePhysioAnalytics();

        return $this->queueExport(
            PhysioExportType::AnalyticsXlsx,
            $this->analyticsPayload($request),
        );
    }

    /**
     * The only export whose whole payload is one gated panel, so it needs that
     * panel's metric key as well as the exports flag — otherwise a plan with
     * exports but without the metric could download a list it cannot see.
     */
    public function unbookedPatients(): RedirectResponse|JsonResponse
    {
        $this->authorizePhysioAnalytics();
        $this->authorizeAnalyticsMetric(PhysioAnalyticsMetricGate::UNBOOKED_PATIENTS_LIST);

        return $this->queueExport(PhysioExportType::UnbookedPatientsXlsx, []);
    }

    public function patientRecord(Request $request): RedirectResponse|JsonResponse
    {
        $this->authorizeTherapistProfile();
        $this->authorizeDocumentExports();

        $patientId = EncryptedId::decode((string) $request->input('patient_id'));
        $this->guard->authorizePatientOwnership($patientId, (int) auth()->id());

        return $this->queueExport(PhysioExportType::PatientRecordPdf, [
            'patient_id' => (string) $request->input('patient_id'),
            'sections' => $this->normalizedSections($request, [
                'personal_info', 'referral', 'medications',
                'medical_history', 'surgical_history',
                'rehabilitation', 'cases', 'notes',
            ]),
        ]);
    }

    public function caseReport(Request $request): RedirectResponse|JsonResponse
    {
        $this->authorizeTherapistProfile();
        $this->authorizeDocumentExports();

        $patientId = EncryptedId::decode((string) $request->input('patient_id'));
        $caseId = EncryptedId::decode((string) $request->input('case_id'));
        $this->authorizeCase($patientId, $caseId);

        return $this->queueExport(PhysioExportType::CaseReportPdf, [
            'patient_id' => (string) $request->input('patient_id'),
            'case_id' => (string) $request->input('case_id'),
            'sections' => $this->normalizedSections($request, [
                'personal_info', 'referral', 'cases', 'notes',
            ]),
        ]);
    }

    /**
     * One ICF chart of a case, as a PDF. The chart must be one of that case's; rendering re-checks the whole chain.
     */
    public function icfChart(Request $request): RedirectResponse|JsonResponse
    {
        $this->authorizeTherapistProfile();
        $this->authorizeDocumentExports();

        $patientId = EncryptedId::decode((string) $request->input('patient_id'));
        $caseId = EncryptedId::decode((string) $request->input('case_id'));
        $chartId = EncryptedId::decode((string) $request->input('chart_id'));
        $this->authorizeCase($patientId, $caseId);
        abort_unless(IcfChart::query()->whereKey($chartId)->where('injury_id', $caseId)->exists(), 404);

        return $this->queueExport(PhysioExportType::IcfChartPdf, [
            'patient_id' => (string) $request->input('patient_id'),
            'case_id' => (string) $request->input('case_id'),
            'chart_id' => (string) $request->input('chart_id'),
        ]);
    }

    /**
     * This session's program for the patient. The size gate runs here, so an oversized program gets a
     * message at once instead of a failed job. Rendering re-checks the whole ownership chain.
     */
    public function exerciseProgram(Request $request): RedirectResponse|JsonResponse
    {
        $this->authorizeTherapistProfile();
        $this->authorizeDocumentExports();

        $patientId = EncryptedId::decode((string) $request->input('patient_id'));
        $caseId = EncryptedId::decode((string) $request->input('case_id'));
        $sessionId = EncryptedId::decode((string) $request->input('session_id'));
        $this->authorizeCase($patientId, $caseId);
        $this->guard->authorizeSessionBelongsToCase($sessionId, $caseId);
        $scope = ExerciseProgramScope::tryFrom((string) $request->input('scope', ExerciseProgramScope::All->value));

        if ($scope === null) {
            throw ValidationException::withMessages(['scope' => 'Choose homework, in clinic or both.']);
        }

        $exerciseCount = $scope->apply(SessionExercise::query())->where('session_id', $sessionId)->count();

        // A homework-only or in-clinic-only program with nothing in it is refused; "all" keeps its old behaviour.
        if ($exerciseCount === 0 && $scope !== ExerciseProgramScope::All) {
            throw ValidationException::withMessages(['scope' => $scope === ExerciseProgramScope::Homework
                ? 'This session has no homework exercises.'
                : 'This session has no in-clinic exercises.']);
        }

        if ($exerciseCount > ExportExerciseProgramAction::MAX_EXERCISES) {
            throw ValidationException::withMessages([
                'session_id' => ExerciseProgramTooLargeException::overLimit(
                    $exerciseCount,
                    ExportExerciseProgramAction::MAX_EXERCISES,
                )->getMessage(),
            ]);
        }

        return $this->queueExport(PhysioExportType::ExerciseProgramPdf, [
            'patient_id' => $patientId,
            'case_id' => $caseId,
            'session_id' => $sessionId,
            'scope' => $scope->value,
        ]);
    }

    public function incomeStatement(Request $request): RedirectResponse|JsonResponse
    {
        $this->authorizeTherapistProfile();
        $this->authorizeDocumentExports();

        $currency = (string) $request->input('currency', 'USD');

        if (! in_array($currency, ['USD', 'LBP'], true)) {
            throw ValidationException::withMessages(['currency' => 'Choose USD or LBP.']);
        }

        return $this->queueExport(PhysioExportType::IncomeStatementPdf, [
            'period' => (string) $request->input('period', 'monthly'),
            'date_from' => (string) $request->input('date_from', ''),
            'date_to' => (string) $request->input('date_to', ''),
            'currency' => $currency,
            'lbp_rate' => (float) (auth()->user()?->therapistProfile?->lbp_rate ?? 90000.0),
        ]);
    }

    public function appointmentsDay(Request $request): RedirectResponse|JsonResponse
    {
        $this->authorizeTherapistProfile();
        $this->authorizeDocumentExports();

        return $this->queueExport(PhysioExportType::AppointmentsDayPdf, [
            'year' => (int) $request->input('year', now()->year),
            'month' => (int) $request->input('month', now()->month),
            'day' => (int) $request->input('day', now()->day),
        ]);
    }

    public function appointmentsWeek(Request $request): RedirectResponse|JsonResponse
    {
        $this->authorizeTherapistProfile();
        $this->authorizeDocumentExports();

        return $this->queueExport(PhysioExportType::AppointmentsWeekPdf, [
            'year' => (int) $request->input('year', now()->year),
            'month' => (int) $request->input('month', now()->month),
            'day' => (int) $request->input('day', now()->day),
        ]);
    }

    public function appointmentsMonth(Request $request): RedirectResponse|JsonResponse
    {
        $this->authorizeTherapistProfile();
        $this->authorizeDocumentExports();

        return $this->queueExport(PhysioExportType::AppointmentsMonthPdf, [
            'year' => (int) $request->input('year', now()->year),
            'month' => (int) $request->input('month', now()->month),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function analyticsPayload(Request $request): array
    {
        return [
            'period' => (string) $request->input('period', 'monthly'),
            'date_from' => (string) $request->input('date_from', ''),
            'date_to' => (string) $request->input('date_to', ''),
        ];
    }

    /**
     * @param  list<string>  $allowed
     * @return list<string>
     */
    private function normalizedSections(Request $request, array $allowed): array
    {
        /** @var list<string> $requested */
        $requested = array_values(array_filter(
            (array) $request->input('sections', []),
            static fn (mixed $section): bool => is_string($section) && $section !== '',
        ));

        return array_values(array_intersect($requested, $allowed));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function queueExport(PhysioExportType $type, array $payload): RedirectResponse|JsonResponse
    {
        $this->authorize('create', PhysioExportRequest::class);

        $therapistId = (int) auth()->id();
        $wantsJson = request()->expectsJson() || request()->wantsJson();

        try {
            $this->requestExportAction->execute(new RequestPhysioExportData(
                exportType: $type,
                therapistId: $therapistId,
                requestedBy: $therapistId,
                payload: $payload,
            ));

            $title = $type->label().' queued';
            $body = "We'll add a Download notification to your bell menu when it's ready.";

            if ($wantsJson) {
                return response()->json([
                    'status' => 'queued',
                    'title' => $title,
                    'body' => $body,
                ]);
            }

            session()->flash('status', $title.': '.$body);
        } catch (PhysioExportAlreadyInProgressException $exception) {
            $title = 'Export already in progress';
            $body = $exception->getMessage();

            if ($wantsJson) {
                return response()->json([
                    'status' => 'already_in_progress',
                    'title' => $title,
                    'body' => $body,
                ]);
            }

            session()->flash('status', $title.': '.$body);
        }

        return redirect()->back();
    }

    private function authorizePhysioAnalytics(): void
    {
        $this->authorizeTherapistProfile();
        $this->authorize('viewAny', Patient::class);

        $therapistUserId = (int) auth()->id();

        abort_unless(
            app(FeatureAccessService::class)->analyticsExportsEnabled($therapistUserId),
            403,
        );
    }

    /**
     * The non-analytics exports. Granted to every tier in this release;
     * the check exists so a plan can switch them off later.
     */
    private function authorizeDocumentExports(): void
    {
        abort_unless(
            app(FeatureAccessService::class)->documentExportsEnabled((int) auth()->id()),
            403,
        );
    }

    private function authorizeAnalyticsMetric(string $metricKey): void
    {
        abort_unless(
            app(PhysioAnalyticsMetricGate::class)->access((int) auth()->id())[$metricKey] ?? false,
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

    private function authorizeCase(int $patientId, int $caseId): void
    {
        $therapistUserId = (int) auth()->id();
        $this->guard->authorizePatientOwnership($patientId, $therapistUserId);

        $patient = Patient::query()->findOrFail($patientId);
        $this->guard->authorizeCaseOwnership($caseId, (int) $patient->user_id, $therapistUserId);
    }
}
