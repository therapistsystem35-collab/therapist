<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Actions;

use App\Core\Export\ExportLogoHelper;
use App\Core\Export\PrintText;
use App\Core\Pdf\PdfRenderer;
use App\Domains\Exports\Support\CaseReportExportLimits;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;

/**
 * Render a patient-portal case report as PDF bytes (resources/js/print/PatientCaseReport.tsx), in the app locale (dates go as Y-m-d, status as its code; the template formats both).
 *
 * On-demand render only — nothing is written to storage. Authorization is
 * the caller's responsibility. Session hydration is bounded for request-path safety.
 */
final class RenderPatientCaseReportAction
{
    public function __construct(
        private readonly PdfRenderer $pdfRenderer,
    ) {}

    public function execute(Injury $injury): string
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
            'workoutSessions.sessionExercises' => static fn ($query) => $query->homework(),
            'workoutSessions.sessionExercises.exercise',
        ]);

        $patient = $injury->patient;
        $patientUser = $patient?->user ?? $injury->user;
        $therapist = $injury->therapist;
        $profile = $therapist?->therapistProfile;

        return $this->pdfRenderer->render('patient-case-report', [
            'logo' => ExportLogoHelper::logoDataUri(),
            'therapist' => [
                'name' => (string) ($therapist?->fullName() ?? ''),
                'clinicAddress' => PrintText::text($profile?->clinic_address),
                'license' => PrintText::text($profile?->license_nb),
                'email' => PrintText::text($therapist?->email),
            ],
            'generatedAt' => PrintText::date($injury->report_generated_at, 'Y-m-d'),
            'caseTitle' => PrintText::text($injury->title),
            'patientName' => trim(implode(' ', array_filter([
                $patientUser?->first_name,
                $patientUser?->middle_name,
                $patientUser?->last_name,
            ]))),
            'dateOfBirth' => PrintText::date($patientUser?->date_of_birth, 'Y-m-d'),
            'casePeriod' => $injury->injury_date || $injury->end_date
                ? ['start' => PrintText::date($injury->injury_date, 'Y-m-d'), 'end' => PrintText::date($injury->end_date, 'Y-m-d')]
                : null,
            'facts' => [
                'diagnosis' => PrintText::text($injury->diagnose),
                'severity' => PrintText::text($injury->severity),
                'status' => (string) $injury->status,
                'referredBy' => PrintText::text($patient?->reffered_by),
            ],
            'referral' => [
                'date' => PrintText::date($patient?->referred_date, 'Y-m-d'),
                'complaint' => PrintText::text($patient?->note),
                'medicalHistory' => PrintText::text($patient?->pmh),
                'healthStatus' => PrintText::text($patient?->general_health_status),
                'medication' => PrintText::text($patient?->referral_medication),
                'activities' => [
                    'personal' => PrintText::text($injury->activities_personal),
                    'work' => PrintText::text($injury->activities_work),
                    'devices' => PrintText::text($injury->activities_devices),
                ],
            ],
            'notes' => PrintText::text($injury->notes),
            'sessions' => $injury->workoutSessions->map(static fn (WorkoutSession $session): array => [
                'date' => PrintText::date($session->session_date, 'Y-m-d'),
                'durationMinutes' => $session->duration_minutes ? (int) $session->duration_minutes : null,
                'exercises' => $session->sessionExercises
                    ->map(static fn (SessionExercise $row): ?string => $row->exercise?->name)
                    ->filter()
                    ->values()
                    ->implode(', '),
            ])->values()->all(),
        ]);
    }
}
