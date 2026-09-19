<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Actions;

use App\Core\Export\ExportLogoHelper;
use App\Domains\Exports\Support\CaseReportExportLimits;
use App\Domains\Injuries\Models\Injury;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Support\Collection;

/**
 * Render a patient-portal case report as a downloadable PDF.
 *
 * On-demand render only — nothing is written to storage. Authorization is
 * the caller's responsibility. Session hydration is bounded for request-path safety.
 */
final class RenderPatientCaseReportAction
{
    public function execute(Injury $injury): DomPdf
    {
        $injury->load([
            'patient.user',
            'user',
            'therapist.therapistProfile',
            'workoutSessions' => static function ($query): void {
                $query->orderBy('session_date')
                    ->orderBy('id')
                    ->limit(CaseReportExportLimits::MAX_SESSIONS);
            },
            'workoutSessions.sessionExercises.exercise',
        ]);

        $patient = $injury->patient;
        $sessions = $injury->workoutSessions;

        return Pdf::loadView('exports.patient-case-report', [
            'case' => $injury,
            'patient' => $patient,
            'patientUser' => $patient?->user ?? $injury->user,
            'sessions' => $sessions,
            'painTrend' => $this->computePainTrend($sessions),
            'therapist' => $injury->therapist,
            'therapistProfile' => $injury->therapist?->therapistProfile,
            'logoDataUri' => ExportLogoHelper::logoDataUri(),
        ])->setPaper('A4', 'portrait');
    }

    /**
     * @param  Collection<int, \App\Domains\Sessions\Models\WorkoutSession>  $sessions
     * @return array{
     *     session_count: int,
     *     avg_before: float|null,
     *     avg_after: float|null,
     * }
     */
    private function computePainTrend(Collection $sessions): array
    {
        $withPain = $sessions->filter(
            static fn ($session): bool => $session->pain_level_before !== null
                || $session->pain_level_after !== null,
        );

        $beforeValues = $withPain
            ->pluck('pain_level_before')
            ->filter(static fn ($value): bool => $value !== null);

        $afterValues = $withPain
            ->pluck('pain_level_after')
            ->filter(static fn ($value): bool => $value !== null);

        return [
            'session_count' => $withPain->count(),
            'avg_before' => $beforeValues->isNotEmpty()
                ? round((float) $beforeValues->avg(), 1)
                : null,
            'avg_after' => $afterValues->isNotEmpty()
                ? round((float) $afterValues->avg(), 1)
                : null,
        ];
    }
}
