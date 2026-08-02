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
        'appointmentCount' => 'Counting appointments…',
        'attendanceRate' => 'Checking attendance…',
        'commonBodyAreas' => 'Checking common body areas…',
        'getTodayAppointments' => 'Loading today’s schedule…',
        'searchAppointments' => 'Searching appointments…',
        'getUpcomingAppointments' => 'Loading upcoming appointments…',
        'getMissedAppointments' => 'Finding missed appointments…',
        'searchPatients' => 'Searching patients…',
        'getPatient' => 'Loading patient details…',
        'getPatientSummary' => 'Summarizing patient…',
        'getDiagnosis' => 'Checking diagnosis…',
        'getTreatmentPlan' => 'Loading treatment plan…',
        'getPatientSessions' => 'Loading sessions…',
        'getLastSession' => 'Loading last session…',
        'getSessionSummary' => 'Loading session details…',
        'searchExercises' => 'Searching exercises…',
        'getExercise' => 'Loading exercise…',
        'getAssignedExercises' => 'Loading assigned exercises…',
        'getProgressSummary' => 'Checking case progress…',
    ];

    public static function for(string $toolName): string
    {
        return self::MAP[$toolName] ?? self::DEFAULT;
    }
}
