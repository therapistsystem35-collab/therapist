<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Core\Export\ExportResponse;
use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\PatientPortal\Actions\RenderPatientCaseReportAction;
use App\Domains\PatientPortal\Actions\RenderPatientSessionReportAction;
use App\Domains\PatientPortal\Interface\Repositories\IPatientPortalRepository;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PatientExportController extends Controller
{
    public function caseReport(
        string $injuryId,
        RenderPatientCaseReportAction $action,
        IPatientPortalRepository $repository,
        IAuditLogService $auditLogService,
    ): StreamedResponse {
        $injuryId = EncryptedId::decode($injuryId);

        $userId = (int) auth()->id();
        abort_unless(auth()->user()?->isPatient(), 403);

        $injury = Injury::query()->find($injuryId);
        abort_unless($injury instanceof Injury, Response::HTTP_NOT_FOUND);

        $patient = $this->resolvePatient($injury);
        abort_unless($patient instanceof Patient, Response::HTTP_NOT_FOUND);

        abort_unless($repository->userOwnsPatient($userId, (int) $patient->id), Response::HTTP_FORBIDDEN);
        abort_unless(
            $patient->reports_access_status === PatientReportsAccessStatus::Approved,
            Response::HTTP_FORBIDDEN,
        );
        abort_unless(
            $injury->status === 'closed' && $injury->hasReport(),
            Response::HTTP_FORBIDDEN,
        );

        $pdf = $action->execute($injury);
        $auditLogService->log('patient.case_report_downloaded', $injury, $userId);

        return ExportResponse::streamPdf(
            $pdf,
            'case-report-'.$injuryId.'-'.now()->format('Y-m-d').'.pdf',
        );
    }

    public function sessionReport(
        string $sessionId,
        RenderPatientSessionReportAction $action,
        IPatientPortalRepository $repository,
        IAuditLogService $auditLogService,
    ): StreamedResponse {
        $sessionId = EncryptedId::decode($sessionId);

        $userId = (int) auth()->id();
        abort_unless(auth()->user()?->isPatient(), 403);

        $session = WorkoutSession::query()->with('injury')->find($sessionId);
        abort_unless($session instanceof WorkoutSession, Response::HTTP_NOT_FOUND);

        $injury = $session->injury;
        abort_unless($injury instanceof Injury, Response::HTTP_NOT_FOUND);

        $patient = $this->resolvePatient($injury);
        abort_unless($patient instanceof Patient, Response::HTTP_NOT_FOUND);

        abort_unless($repository->userOwnsPatient($userId, (int) $patient->id), Response::HTTP_FORBIDDEN);
        abort_unless(
            $patient->reports_access_status === PatientReportsAccessStatus::Approved,
            Response::HTTP_FORBIDDEN,
        );

        $pdf = $action->execute($session);
        $auditLogService->log('patient.session_report_downloaded', $session, $userId);

        return ExportResponse::streamPdf(
            $pdf,
            'session-report-'.$sessionId.'-'.now()->format('Y-m-d').'.pdf',
        );
    }

    private function resolvePatient(Injury $injury): ?Patient
    {
        return Patient::query()
            ->where('user_id', $injury->user_id)
            ->where('therapist_id', $injury->therapist_id)
            ->first();
    }
}
