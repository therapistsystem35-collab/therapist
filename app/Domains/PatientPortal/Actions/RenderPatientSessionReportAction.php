<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Actions;

use App\Core\Export\ExportLogoHelper;
use App\Core\Pdf\PdfRenderer;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use Carbon\Carbon;

/**
 * Render a patient-portal single-session report as PDF bytes
 * (resources/js/print/PatientSessionReport.tsx), in the app locale (dates go as Y-m-d; the template formats them).
 *
 * On-demand render only — nothing is written to storage. Authorization is
 * the caller's responsibility.
 */
final class RenderPatientSessionReportAction
{
    public function __construct(
        private readonly PdfRenderer $pdfRenderer,
    ) {}

    public function execute(WorkoutSession $session): string
    {
        $session->load([
            'injury.patient.user',
            'injury.user',
            'injury.therapist.therapistProfile',
            'sessionExercises' => static fn ($query) => $query->homework(),
            'sessionExercises.exercise',
        ]);

        $injury = $session->injury;
        $patientUser = $injury?->patient?->user ?? $injury?->user;
        $therapist = $injury?->therapist;
        $profile = $therapist?->therapistProfile;

        [$sessionNumber, $totalSessions] = $this->sessionStats($session);

        return $this->pdfRenderer->render('patient-session-report', [
            'logo' => ExportLogoHelper::logoDataUri(),
            'therapist' => [
                'name' => (string) ($therapist?->fullName() ?? ''),
                'clinicAddress' => self::text($profile?->clinic_address),
                'license' => self::text($profile?->license_nb),
                'email' => self::text($therapist?->email),
            ],
            'sessionNumber' => $sessionNumber,
            'totalSessions' => $totalSessions,
            'caseTitle' => self::text($injury?->title),
            'patientName' => trim(implode(' ', array_filter([
                $patientUser?->first_name,
                $patientUser?->middle_name,
                $patientUser?->last_name,
            ]))),
            'dateOfBirth' => $patientUser?->date_of_birth ? Carbon::parse($patientUser->date_of_birth)->format('Y-m-d') : null,
            'date' => $session->session_date ? Carbon::parse($session->session_date)->format('Y-m-d') : null,
            'durationMinutes' => $session->duration_minutes !== null ? (int) $session->duration_minutes : null,
            'painBefore' => $session->pain_level_before !== null ? (int) $session->pain_level_before : null,
            'painAfter' => $session->pain_level_after !== null ? (int) $session->pain_level_after : null,
            'exercises' => $session->sessionExercises->map(static fn (SessionExercise $row): array => [
                'name' => self::text($row->exercise?->name),
                'sets' => $row->sets !== null ? (int) $row->sets : null,
                'reps' => $row->reps !== null ? (int) $row->reps : null,
                'durationSeconds' => $row->duration_seconds !== null ? (int) $row->duration_seconds : null,
                'equipment' => self::text($row->eequipment),
                'notes' => self::text($row->notes),
            ])->values()->all(),
            'note' => filled($session->notes) ? (string) $session->notes : null,
        ]);
    }

    private static function text(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : $text;
    }

    /**
     * Compute the 1-based position and total count for a session within its
     * case using two indexed COUNT queries instead of loading all siblings.
     *
     * Ordering mirrors the original: session_date ASC, id ASC.
     *
     * @return array{int, int} [sessionNumber, totalSessions]
     */
    private function sessionStats(WorkoutSession $session): array
    {
        $injuryId = (int) $session->injury_id;
        $sessionDate = $session->session_date;
        $sessionId = (int) $session->id;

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
