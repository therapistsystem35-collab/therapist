<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Core\Support\EncryptedId;
use App\Domains\Exports\Actions\RequestPatientExportAction;
use App\Domains\Exports\DTO\RequestPatientExportData;
use App\Domains\Exports\Enums\PatientExportType;
use App\Domains\Exports\Exceptions\PatientExportAlreadyInProgressException;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Repositories\PatientPortalRepository;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * JSON form of PatientExportController. The Blade routes stay GET redirects.
 */
final class PatientExportsController
{
    public function __construct(
        private readonly RequestPatientExportAction $requestExportAction,
        private readonly PatientPortalRepository $repository,
    ) {}

    public function caseReport(Request $request, string $injury): JsonResponse
    {
        $userId = $this->viewerId($request);
        $injuryId = EncryptedId::decode($injury);
        $record = Injury::query()->find($injuryId);
        abort_unless($record instanceof Injury, 404);

        $patient = $this->relationship($record);
        abort_unless($patient instanceof Patient, 404);
        abort_unless($this->repository->userOwnsPatient($userId, (int) $patient->id), 403);
        abort_unless($patient->reports_access_status === PatientReportsAccessStatus::Approved, 403);
        abort_unless($record->status === 'closed', 403);

        return $this->queue(PatientExportType::CaseReportPdf, $userId, ['injury_id' => $injuryId]);
    }

    public function sessionReport(Request $request, string $session): JsonResponse
    {
        $userId = $this->viewerId($request);
        $sessionId = EncryptedId::decode($session);
        $record = WorkoutSession::query()->with('injury')->find($sessionId);
        abort_unless($record instanceof WorkoutSession, 404);

        $injury = $record->injury;
        abort_unless($injury instanceof Injury, 404);

        $patient = $this->relationship($injury);
        abort_unless($patient instanceof Patient, 404);
        abort_unless($this->repository->userOwnsPatient($userId, (int) $patient->id), 403);
        abort_unless($patient->reports_access_status === PatientReportsAccessStatus::Approved, 403);

        return $this->queue(PatientExportType::SessionReportPdf, $userId, ['session_id' => $sessionId]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function queue(PatientExportType $type, int $userId, array $payload): JsonResponse
    {
        try {
            $this->requestExportAction->execute(new RequestPatientExportData(
                exportType: $type,
                patientUserId: $userId,
                requestedBy: $userId,
                payload: $payload,
            ));
        } catch (PatientExportAlreadyInProgressException $exception) {
            return response()->json([
                'title' => 'Export already in progress',
                'message' => $exception->getMessage(),
            ], 409);
        }

        return response()->json([
            'title' => 'Preparing your PDF',
            'message' => 'You will get a notification with a download link when it is ready.',
        ], 202);
    }

    private function viewerId(Request $request): int
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPatient(), 403);

        return (int) $user->id;
    }

    private function relationship(Injury $injury): ?Patient
    {
        return Patient::query()
            ->where('user_id', $injury->user_id)
            ->where('therapist_id', $injury->therapist_id)
            ->first();
    }
}
