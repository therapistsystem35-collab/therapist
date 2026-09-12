<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Core\Export\ResolvesPeriodDateRange;
use App\Core\Support\EncryptedId;
use App\Domains\Exports\Actions\RequestPhysioExportAction;
use App\Domains\Exports\DTO\RequestPhysioExportData;
use App\Domains\Exports\Enums\PhysioExportType;
use App\Domains\Exports\Exceptions\PhysioExportAlreadyInProgressException;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Interface\Services\IFeatureAccessService;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

final class PhysioExportController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly RequestPhysioExportAction $requestExportAction,
    ) {}

    public function analyticsPdf(Request $request): RedirectResponse
    {
        $this->authorizePhysioAnalytics();

        return $this->queueExport(
            PhysioExportType::AnalyticsPdf,
            $this->analyticsPayload($request),
        );
    }

    public function analyticsXlsx(Request $request): RedirectResponse
    {
        $this->authorizePhysioAnalytics();

        return $this->queueExport(
            PhysioExportType::AnalyticsXlsx,
            $this->analyticsPayload($request),
        );
    }

    public function inactivePatients(): RedirectResponse
    {
        $this->authorizePhysioAnalytics();

        return $this->queueExport(PhysioExportType::InactivePatientsXlsx, []);
    }

    public function patientRecord(Request $request): RedirectResponse
    {
        $this->authorizeTherapistProfile();

        $patientId = EncryptedId::decode((string) $request->input('patient_id'));
        $this->authorizePatientOwnership($patientId);

        return $this->queueExport(PhysioExportType::PatientRecordPdf, [
            'patient_id' => (string) $request->input('patient_id'),
            'sections' => $this->normalizedSections($request, [
                'personal_info', 'referral', 'medications',
                'medical_history', 'surgical_history',
                'rehabilitation', 'cases', 'notes',
            ]),
        ]);
    }

    public function caseReport(Request $request): RedirectResponse
    {
        $this->authorizeTherapistProfile();

        $patientId = EncryptedId::decode((string) $request->input('patient_id'));
        $caseId = EncryptedId::decode((string) $request->input('case_id'));
        $this->authorizePatientOwnership($patientId);

        $patient = Patient::query()->findOrFail($patientId);
        $this->authorizeCaseBelongsToPatient($caseId, (int) $patient->user_id);

        return $this->queueExport(PhysioExportType::CaseReportPdf, [
            'patient_id' => (string) $request->input('patient_id'),
            'case_id' => (string) $request->input('case_id'),
            'sections' => $this->normalizedSections($request, [
                'personal_info', 'referral', 'cases', 'notes',
            ]),
        ]);
    }

    public function incomeStatement(Request $request): RedirectResponse
    {
        $this->authorizeTherapistProfile();

        $currency = (string) $request->input('currency', 'USD');

        if (! in_array($currency, ['USD', 'LBP'], true)) {
            abort(422);
        }

        return $this->queueExport(PhysioExportType::IncomeStatementPdf, [
            'period' => (string) $request->input('period', 'monthly'),
            'date_from' => (string) $request->input('date_from', ''),
            'date_to' => (string) $request->input('date_to', ''),
            'currency' => $currency,
            'lbp_rate' => (float) (auth()->user()?->therapistProfile?->lbp_rate ?? 90000.0),
        ]);
    }

    public function appointmentsDay(Request $request): RedirectResponse
    {
        $this->authorizeTherapistProfile();

        return $this->queueExport(PhysioExportType::AppointmentsDayPdf, [
            'year' => (int) $request->input('year', now()->year),
            'month' => (int) $request->input('month', now()->month),
            'day' => (int) $request->input('day', now()->day),
        ]);
    }

    public function appointmentsWeek(Request $request): RedirectResponse
    {
        $this->authorizeTherapistProfile();

        return $this->queueExport(PhysioExportType::AppointmentsWeekPdf, [
            'year' => (int) $request->input('year', now()->year),
            'month' => (int) $request->input('month', now()->month),
            'day' => (int) $request->input('day', now()->day),
        ]);
    }

    public function appointmentsMonth(Request $request): RedirectResponse
    {
        $this->authorizeTherapistProfile();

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
    private function queueExport(PhysioExportType $type, array $payload): RedirectResponse
    {
        $this->authorize('create', PhysioExportRequest::class);

        $therapistId = (int) auth()->id();

        try {
            $this->requestExportAction->execute(new RequestPhysioExportData(
                exportType: $type,
                therapistId: $therapistId,
                requestedBy: $therapistId,
                payload: $payload,
            ));

            Notification::make()
                ->title('Export queued')
                ->body('We will notify you when your file is ready.')
                ->info()
                ->send();
        } catch (PhysioExportAlreadyInProgressException $exception) {
            Notification::make()
                ->title('Export already in progress')
                ->body($exception->getMessage())
                ->warning()
                ->send();
        }

        return redirect()->back();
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
