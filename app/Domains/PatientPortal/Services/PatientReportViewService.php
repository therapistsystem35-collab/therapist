<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Services;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\PatientPortal\Actions\RenderPatientCaseReportAction;
use App\Domains\PatientPortal\Actions\RenderPatientSessionReportAction;
use App\Domains\PatientPortal\Interface\Repositories\IPatientPortalRepository;
use App\Domains\PatientPortal\Interface\Services\IPatientReportViewService;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\Models\TherapistProfile;
use Symfony\Component\HttpFoundation\Response;

final class PatientReportViewService implements IPatientReportViewService
{
    public function __construct(
        private readonly IPatientPortalRepository $repository,
        private readonly IAuditLogService $auditLogService,
        private readonly RenderPatientCaseReportAction $renderCaseReport,
        private readonly RenderPatientSessionReportAction $renderSessionReport,
    ) {}

    public function getCaseReportForViewing(int $injuryId, int $userId): array
    {
        $injury = Injury::query()->find($injuryId);
        abort_unless($injury instanceof Injury, Response::HTTP_NOT_FOUND);

        $patient = $this->resolvePatient($injury);
        abort_unless($patient instanceof Patient, Response::HTTP_NOT_FOUND);

        abort_unless(
            $this->repository->userOwnsPatient($userId, (int) $patient->id),
            Response::HTTP_FORBIDDEN,
        );
        abort_unless(
            $patient->reports_access_status === PatientReportsAccessStatus::Approved,
            Response::HTTP_FORBIDDEN,
        );
        abort_unless(
            $injury->status === 'closed' && $injury->hasReport(),
            Response::HTTP_FORBIDDEN,
        );

        $pdf = $this->renderCaseReport->execute($injury);

        $this->auditLogService->log('patient.case_report_viewed', $injury);

        return [
            'pdf' => $pdf,
            'filename' => 'case-report-'.$injuryId.'-'.now()->format('Y-m-d').'.pdf',
        ];
    }

    public function getSessionReportForViewing(int $sessionId, int $userId): array
    {
        $session = WorkoutSession::query()->with('injury')->find($sessionId);
        abort_unless($session instanceof WorkoutSession, Response::HTTP_NOT_FOUND);

        $injury = $session->injury;
        abort_unless($injury instanceof Injury, Response::HTTP_NOT_FOUND);

        $patient = $this->resolvePatient($injury);
        abort_unless($patient instanceof Patient, Response::HTTP_NOT_FOUND);

        abort_unless(
            $this->repository->userOwnsPatient($userId, (int) $patient->id),
            Response::HTTP_FORBIDDEN,
        );
        abort_unless(
            $patient->reports_access_status === PatientReportsAccessStatus::Approved,
            Response::HTTP_FORBIDDEN,
        );

        $pdf = $this->renderSessionReport->execute($session);

        $this->auditLogService->log('patient.session_report_viewed', $session);

        return [
            'pdf' => $pdf,
            'filename' => 'session-report-'.$sessionId.'-'.now()->format('Y-m-d').'.pdf',
        ];
    }

    private function resolvePatient(Injury $injury): ?Patient
    {
        $therapistProfileId = TherapistProfile::query()
            ->where('user_id', $injury->therapist_id)
            ->value('id');

        if ($therapistProfileId === null) {
            return null;
        }

        return Patient::query()
            ->where('user_id', $injury->user_id)
            ->where('therapist_id', $therapistProfileId)
            ->first();
    }
}
