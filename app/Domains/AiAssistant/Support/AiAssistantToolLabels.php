<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

/**
 * Therapist-facing labels for Copilot tool-calling status (no schema leakage).
 */
final class AiAssistantToolLabels
{
    private const DEFAULT = 'Looking up records…';

    /** @var array<string, string> */
    private const MAP = [
        'patientCount' => 'Counting your patients…',
        'caseCount' => 'Counting cases…',
        'appointmentCount' => 'Counting appointments…',
        'attendanceRate' => 'Checking attendance…',
        'commonBodyAreas' => 'Checking common body areas…',
        'getPracticeStats' => 'Loading practice stats…',
        'getTodayAppointments' => 'Loading today’s schedule…',
        'searchAppointments' => 'Searching appointments…',
        'getUpcomingAppointments' => 'Loading upcoming appointments…',
        'getMissedAppointments' => 'Finding missed appointments…',
        'searchPatients' => 'Searching patients…',
        'getPatient' => 'Loading patient details…',
        'getPatientSummary' => 'Summarizing patient…',
        'listPatientCases' => 'Loading patient cases…',
        'listPendingFollowUps' => 'Checking follow-ups…',
        'getDiagnosis' => 'Checking diagnosis…',
        'getTreatmentPlan' => 'Loading treatment plan…',
        'getPatientSessions' => 'Loading sessions…',
        'getLastSession' => 'Loading last session…',
        'getSessionSummary' => 'Loading session details…',
        'exerciseCount' => 'Counting exercises…',
        'searchExercises' => 'Searching exercises…',
        'getExercise' => 'Loading exercise…',
        'getAssignedExercises' => 'Loading assigned exercises…',
        'getProgressSummary' => 'Checking case progress…',
        'getSubscription' => 'Checking your subscription…',
        'getIncomeSummary' => 'Loading income summary…',
        'listTemplates' => 'Loading templates…',
    ];

    public static function for(string $toolName): string
    {
        return self::MAP[$toolName] ?? self::DEFAULT;
    }
}
