<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Actions;

use App\Core\Export\ExportLogoHelper;
use App\Domains\Sessions\Models\WorkoutSession;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;

/**
 * Render a patient-portal single-session report as a downloadable PDF.
 *
 * On-demand render only — nothing is written to storage. Authorization is
 * the caller's responsibility.
 */
final class RenderPatientSessionReportAction
{
    public function execute(WorkoutSession $session): DomPdf
    {
        $session->load([
            'injury.patient.user',
            'injury.user',
            'injury.therapist.therapistProfile',
            'sessionExercises.exercise',
        ]);

        $injury = $session->injury;
        $patient = $injury?->patient;

        [$sessionNumber, $totalSessions] = $this->sessionStats($session);

        return Pdf::loadView('exports.patient-session-report', [
            'session'          => $session,
            'case'             => $injury,
            'patient'          => $patient,
            'patientUser'      => $patient?->user ?? $injury?->user,
            'sessionNumber'    => $sessionNumber,
            'totalSessions'    => $totalSessions,
            'therapist'        => $injury?->therapist,
            'therapistProfile' => $injury?->therapist?->therapistProfile,
            'logoDataUri'      => ExportLogoHelper::logoDataUri(),
        ])->setPaper('A4', 'portrait');
    }

    /**
     * Compute the 1-based position and total count for a session within its
     * case using two indexed COUNT queries instead of loading all siblings.
     *
     * Ordering mirrors the original: session_date ASC, id ASC.
     *
     * @return array{int, int}  [sessionNumber, totalSessions]
     */
    private function sessionStats(WorkoutSession $session): array
    {
        $injuryId    = (int) $session->injury_id;
        $sessionDate = $session->session_date;
        $sessionId   = (int) $session->id;

        $position = WorkoutSession::query()
            ->where('injury_id', $injuryId)
            ->where(function ($q) use ($sessionDate, $sessionId): void {
                $q->where('session_date', '<', $sessionDate)
                    ->orWhere(function ($inner) use ($sessionDate, $sessionId): void {
                        $inner->where('session_date', $sessionDate)
                            ->where('id', '<=', $sessionId);
                    });
            })
            ->count();

        $total = WorkoutSession::query()
            ->where('injury_id', $injuryId)
            ->count();

        return [max(1, $position), $total];
    }
}
