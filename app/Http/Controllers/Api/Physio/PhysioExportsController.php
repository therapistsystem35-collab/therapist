<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Analytics\Physio\Support\PhysioAnalyticsMetricGate;
use App\Domains\Exports\Actions\GeneratePhysioExportDownloadUrlAction;
use App\Domains\Exports\Actions\RequestPhysioExportAction;
use App\Domains\Exports\DTO\RequestPhysioExportData;
use App\Domains\Exports\Enums\PhysioExportType;
use App\Domains\Exports\Exceptions\PhysioExportAlreadyInProgressException;
use App\Domains\Exports\Exceptions\PhysioExportNotAvailableException;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class PhysioExportsController extends Controller
{
    public function __construct(
        private readonly RequestPhysioExportAction $requestExport,
        private readonly FeatureAccessService $features,
        private readonly PhysioAnalyticsMetricGate $metricGate,
    ) {}

    public function store(Request $request, string $type): JsonResponse
    {
        $exportType = PhysioExportType::tryFrom($type);
        abort_if($exportType === null, 404);

        $therapistId = (int) $request->user()?->getAuthIdentifier();
        abort_unless($therapistId !== 0 && $request->user()?->therapistProfile !== null, 403);
        Gate::authorize('create', PhysioExportRequest::class);

        $payload = $this->payloadFor($request, $exportType, $therapistId);

        try {
            $export = $this->requestExport->execute(new RequestPhysioExportData(
                exportType: $exportType,
                therapistId: $therapistId,
                requestedBy: $therapistId,
                payload: $payload,
            ));
        } catch (PhysioExportAlreadyInProgressException $exception) {
            return response()->json([
                'status' => 'already_in_progress',
                'title' => 'Export already in progress',
                'body' => $exception->getMessage(),
            ]);
        }

        return response()->json([
            'status' => 'queued',
            'title' => $exportType->label().' queued',
            'body' => "We'll add a Download notification when it's ready.",
            'data' => [
                'id' => EncryptedId::encode((int) $export->id),
                'type' => $exportType->value,
            ],
        ], 202);
    }

    public function download(
        Request $request,
        string $export,
        GeneratePhysioExportDownloadUrlAction $action,
    ): JsonResponse {
        $exportId = SpaEncryptedId::decodeOrAbort($export);
        $model = PhysioExportRequest::query()->find($exportId);
        abort_if($model === null, 404);
        Gate::authorize('download', $model);

        try {
            $url = $action->execute($model, (int) $request->user()?->getAuthIdentifier());
        } catch (PhysioExportNotAvailableException $exception) {
            abort(409, $exception->getMessage());
        }

        return response()->json(['data' => ['url' => $url]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadFor(Request $request, PhysioExportType $type, int $therapistId): array
    {
        return match ($type) {
            PhysioExportType::AnalyticsPdf, PhysioExportType::AnalyticsXlsx => $this->analyticsPayload($request, $therapistId),
            PhysioExportType::UnbookedPatientsXlsx => $this->unbookedPayload($therapistId),
            PhysioExportType::IncomeStatementPdf => $this->incomePayload($request, $therapistId),
            PhysioExportType::AppointmentsDayPdf => $this->appointmentDayPayload($request, $therapistId),
            PhysioExportType::AppointmentsWeekPdf => $this->appointmentWeekPayload($request, $therapistId),
            PhysioExportType::AppointmentsMonthPdf => $this->appointmentMonthPayload($request, $therapistId),
            PhysioExportType::PatientRecordPdf => $this->patientRecordPayload($request, $therapistId),
            PhysioExportType::CaseReportPdf => $this->caseReportPayload($request, $therapistId),
            PhysioExportType::ExerciseProgramPdf => abort(422, 'Exercise program export stays on the session workspace.'),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function analyticsPayload(Request $request, int $therapistId): array
    {
        Gate::authorize('viewAny', Patient::class);
        abort_unless($this->features->analyticsExportsEnabled($therapistId), 403);

        $validated = $request->validate([
            'period' => ['sometimes', 'string'],
            'date_from' => ['nullable', 'string'],
            'date_to' => ['nullable', 'string'],
        ]);

        return [
            'period' => (string) ($validated['period'] ?? 'monthly'),
            'date_from' => (string) ($validated['date_from'] ?? ''),
            'date_to' => (string) ($validated['date_to'] ?? ''),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function unbookedPayload(int $therapistId): array
    {
        Gate::authorize('viewAny', Patient::class);
        abort_unless($this->features->analyticsExportsEnabled($therapistId), 403);
        abort_unless(
            $this->metricGate->access($therapistId)[PhysioAnalyticsMetricGate::UNBOOKED_PATIENTS_LIST] ?? false,
            403,
        );

        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private function incomePayload(Request $request, int $therapistId): array
    {
        Gate::authorize('viewStatement', Transaction::class);
        abort_unless($this->features->documentExportsEnabled($therapistId), 403);

        $validated = $request->validate([
            'period' => ['sometimes', 'string'],
            'date_from' => ['nullable', 'string'],
            'date_to' => ['nullable', 'string'],
            'currency' => ['sometimes', 'string', Rule::in(['USD', 'LBP'])],
        ]);

        return [
            'period' => (string) ($validated['period'] ?? 'monthly'),
            'date_from' => (string) ($validated['date_from'] ?? ''),
            'date_to' => (string) ($validated['date_to'] ?? ''),
            'currency' => (string) ($validated['currency'] ?? 'USD'),
            'lbp_rate' => (float) ($request->user()?->therapistProfile?->lbp_rate ?? 90000.0),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function appointmentDayPayload(Request $request, int $therapistId): array
    {
        Gate::authorize('viewAny', AppointmentSchedule::class);
        abort_unless($this->features->documentExportsEnabled($therapistId), 403);
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'day' => ['required', 'integer', 'min:1', 'max:31'],
        ]);

        return [
            'year' => (int) $validated['year'],
            'month' => (int) $validated['month'],
            'day' => (int) $validated['day'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function appointmentWeekPayload(Request $request, int $therapistId): array
    {
        Gate::authorize('viewAny', AppointmentSchedule::class);
        abort_unless($this->features->documentExportsEnabled($therapistId), 403);
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'day' => ['required', 'integer', 'min:1', 'max:31'],
        ]);

        return [
            'year' => (int) $validated['year'],
            'month' => (int) $validated['month'],
            'day' => (int) $validated['day'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function appointmentMonthPayload(Request $request, int $therapistId): array
    {
        Gate::authorize('viewAny', AppointmentSchedule::class);
        abort_unless($this->features->documentExportsEnabled($therapistId), 403);
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        return [
            'year' => (int) $validated['year'],
            'month' => (int) $validated['month'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function patientRecordPayload(Request $request, int $therapistId): array
    {
        abort_unless($this->features->documentExportsEnabled($therapistId), 403);
        $validated = $request->validate([
            'patient_id' => ['required', 'string'],
            'sections' => ['sometimes', 'array'],
            'sections.*' => ['string'],
        ]);
        $patientId = SpaEncryptedId::decodeOrAbort((string) $validated['patient_id']);
        $this->assertOwnsPatient($patientId, $therapistId);

        return [
            'patient_id' => (string) $validated['patient_id'],
            'sections' => array_values(array_intersect(
                (array) ($validated['sections'] ?? []),
                [
                    'personal_info', 'referral', 'medications',
                    'medical_history', 'surgical_history',
                    'rehabilitation', 'cases', 'notes',
                ],
            )),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function caseReportPayload(Request $request, int $therapistId): array
    {
        abort_unless($this->features->documentExportsEnabled($therapistId), 403);
        $validated = $request->validate([
            'patient_id' => ['required', 'string'],
            'case_id' => ['required', 'string'],
            'sections' => ['sometimes', 'array'],
            'sections.*' => ['string'],
        ]);
        $patientId = SpaEncryptedId::decodeOrAbort((string) $validated['patient_id']);
        $caseId = SpaEncryptedId::decodeOrAbort((string) $validated['case_id']);
        $this->assertOwnsPatient($patientId, $therapistId);
        $patient = Patient::query()->findOrFail($patientId);
        abort_unless(
            DB::table('injuries')
                ->where('id', $caseId)
                ->where('user_id', (int) $patient->user_id)
                ->where('therapist_id', $therapistId)
                ->exists(),
            403,
        );

        return [
            'patient_id' => (string) $validated['patient_id'],
            'case_id' => (string) $validated['case_id'],
            'sections' => array_values(array_intersect(
                (array) ($validated['sections'] ?? []),
                ['personal_info', 'referral', 'cases', 'notes'],
            )),
        ];
    }

    private function assertOwnsPatient(int $patientId, int $therapistId): void
    {
        abort_unless(
            Patient::query()
                ->where('id', $patientId)
                ->where('therapist_id', $therapistId)
                ->exists(),
            403,
        );
    }
}
