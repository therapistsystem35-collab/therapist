<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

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
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\Response;

/**
 * Queues patient case/session PDFs onto the exports worker (P8-01).
 * Inline PDF viewing stays on PatientReportViewService (separate path).
 */
final class PatientExportController extends Controller
{
    public function __construct(
        private readonly RequestPatientExportAction $requestExportAction,
        private readonly PatientPortalRepository $repository,
    ) {}

    public function caseReport(string $injuryId): RedirectResponse
    {
        $injuryId = EncryptedId::decode($injuryId);
        $userId = $this->assertPatientUser();

        $injury = Injury::query()->find($injuryId);
        abort_unless($injury instanceof Injury, Response::HTTP_NOT_FOUND);

        $patient = $this->resolvePatient($injury);
        abort_unless($patient instanceof Patient, Response::HTTP_NOT_FOUND);
        abort_unless($this->repository->userOwnsPatient($userId, (int) $patient->id), Response::HTTP_FORBIDDEN);
        abort_unless(
            $patient->reports_access_status === PatientReportsAccessStatus::Approved,
            Response::HTTP_FORBIDDEN,
        );
        abort_unless($injury->status === 'closed', Response::HTTP_FORBIDDEN);

        return $this->queue(
            PatientExportType::CaseReportPdf,
            $userId,
            ['injury_id' => $injuryId],
        );
    }

    public function sessionReport(string $sessionId): RedirectResponse
    {
        $sessionId = EncryptedId::decode($sessionId);
        $userId = $this->assertPatientUser();

        $session = WorkoutSession::query()->with('injury')->find($sessionId);
        abort_unless($session instanceof WorkoutSession, Response::HTTP_NOT_FOUND);

        $injury = $session->injury;
        abort_unless($injury instanceof Injury, Response::HTTP_NOT_FOUND);

        $patient = $this->resolvePatient($injury);
        abort_unless($patient instanceof Patient, Response::HTTP_NOT_FOUND);
        abort_unless($this->repository->userOwnsPatient($userId, (int) $patient->id), Response::HTTP_FORBIDDEN);
        abort_unless(
            $patient->reports_access_status === PatientReportsAccessStatus::Approved,
            Response::HTTP_FORBIDDEN,
        );

        return $this->queue(
            PatientExportType::SessionReportPdf,
            $userId,
            ['session_id' => $sessionId],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function queue(PatientExportType $type, int $userId, array $payload): RedirectResponse
    {
        try {
            $this->requestExportAction->execute(new RequestPatientExportData(
                exportType: $type,
                patientUserId: $userId,
                requestedBy: $userId,
                payload: $payload,
            ));
        } catch (PatientExportAlreadyInProgressException $exception) {
            Notification::make()
                ->title('Export already in progress')
                ->body($exception->getMessage())
                ->warning()
                ->send();

            return back();
        }

        Notification::make()
            ->title('Preparing your PDF')
            ->body('You will get a notification with a download link when it is ready.')
            ->success()
            ->send();

        return back();
    }

    private function assertPatientUser(): int
    {
        abort_unless(auth()->user()?->isPatient(), 403);

        return (int) auth()->id();
    }

    private function resolvePatient(Injury $injury): ?Patient
    {
        return Patient::query()
            ->where('user_id', $injury->user_id)
            ->where('therapist_id', $injury->therapist_id)
            ->first();
    }
}
