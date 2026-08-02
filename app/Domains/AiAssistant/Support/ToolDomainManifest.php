<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use App\Domains\AiAssistant\Enums\ToolDomain;

/**
 * Lightweight domain → tool-name map (schemas loaded only after domain pick).
 */
final class ToolDomainManifest
{
    /**
     * @return array<string, array{description: string, tools: list<string>}>
     */
    public static function all(): array
    {
        return [
            ToolDomain::Patients->value => [
                'description' => 'Patient lookup, summaries, cases, diagnosis, and treatment plans.',
                'tools' => [
                    'searchPatients',
                    'getPatient',
                    'getPatientSummary',
                    'listPatientCases',
                    'listPendingFollowUps',
                    'getDiagnosis',
                    'getTreatmentPlan',
                    'patientCount',
                ],
            ],
            ToolDomain::Appointments->value => [
                'description' => 'Appointment schedule: today, upcoming, search, missed, and counts.',
                'tools' => [
                    'getTodayAppointments',
                    'getUpcomingAppointments',
                    'searchAppointments',
                    'getMissedAppointments',
                    'appointmentCount',
                ],
            ],
            ToolDomain::Sessions->value => [
                'description' => 'Workout/session notes and session summaries for a patient case.',
                'tools' => [
                    'getPatientSessions',
                    'getLastSession',
                    'getSessionSummary',
                ],
            ],
            ToolDomain::Exercises->value => [
                'description' => 'Exercise library search, details, assignments, and counts.',
                'tools' => [
                    'searchExercises',
                    'getExercise',
                    'getAssignedExercises',
                    'exerciseCount',
                ],
            ],
            ToolDomain::Statistics->value => [
                'description' => 'Practice-wide stats: counts, attendance, body areas, overview.',
                'tools' => [
                    'getPracticeStats',
                    'attendanceRate',
                    'commonBodyAreas',
                    'caseCount',
                ],
            ],
            ToolDomain::Reports->value => [
                'description' => 'Case progress summaries and clinical reports.',
                'tools' => [
                    'getProgressSummary',
                ],
            ],
            ToolDomain::Account->value => [
                'description' => 'Subscription, income summary, and form templates.',
                'tools' => [
                    'getSubscription',
                    'getIncomeSummary',
                    'listTemplates',
                ],
            ],
            ToolDomain::General->value => [
                'description' => 'Ambiguous practice lookups — small starter tool set.',
                'tools' => [
                    'searchPatients',
                    'getTodayAppointments',
                    'getPatientSummary',
                    'getPracticeStats',
                    'patientCount',
                    'appointmentCount',
                ],
            ],
        ];
    }

    public static function description(ToolDomain $domain): string
    {
        return self::all()[$domain->value]['description'] ?? '';
    }

    /**
     * @return list<string>
     */
    public static function tools(ToolDomain $domain): array
    {
        return self::all()[$domain->value]['tools'] ?? [];
    }

    /**
     * Tools assigned to a primary domain (excludes General subset duplicates for completeness checks).
     *
     * @return list<string>
     */
    public static function primaryToolNames(): array
    {
        $names = [];

        foreach (self::all() as $key => $entry) {
            if ($key === ToolDomain::General->value) {
                continue;
            }

            foreach ($entry['tools'] as $tool) {
                $names[] = $tool;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * Manifest text for the optional LLM domain router (no schemas).
     */
    public static function routerCatalog(): string
    {
        $lines = [];

        foreach (self::all() as $key => $entry) {
            if ($key === ToolDomain::General->value) {
                continue;
            }

            $lines[] = "{$key}: {$entry['description']}";
        }

        return implode("\n", $lines);
    }
}
