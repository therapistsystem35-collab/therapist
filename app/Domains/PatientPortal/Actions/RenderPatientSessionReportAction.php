<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Actions;

use App\Core\Export\ExportLogoHelper;
use App\Domains\Sessions\Models\WorkoutSession;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Support\Collection;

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
            'injury.workoutSessions' => static function ($query): void {
                $query->orderBy('session_date')->orderBy('id');
            },
            'sessionExercises.exercise',
        ]);

        $injury = $session->injury;
        $patient = $injury?->patient;
        $caseSessions = $injury?->workoutSessions ?? collect();

        return Pdf::loadView('exports.patient-session-report', [
            'session' => $session,
            'case' => $injury,
            'patient' => $patient,
            'patientUser' => $patient?->user ?? $injury?->user,
            'sessionNumber' => $this->sessionPosition($caseSessions, $session),
            'totalSessions' => $caseSessions->count(),
            'therapist' => $injury?->therapist,
            'therapistProfile' => $injury?->therapist?->therapistProfile,
            'logoDataUri' => ExportLogoHelper::logoDataUri(),
        ])->setPaper('A4', 'portrait');
    }

    /**
     * @param  Collection<int, WorkoutSession>  $caseSessions
     */
    private function sessionPosition(Collection $caseSessions, WorkoutSession $session): int
    {
        $index = $caseSessions->search(
            static fn (WorkoutSession $row): bool => (int) $row->id === (int) $session->id,
        );

        return $index === false ? 1 : $index + 1;
    }
}
