<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use App\Domains\AiAssistant\Enums\ToolDomain;
use App\Domains\AiAssistant\Enums\ToolProfile;

/**
 * Within-domain tool subsets: basic (common lookups) vs detailed (full domain).
 */
final class ToolProfileManifest
{
    /**
     * @return array<string, list<string>>
     */
    private static function basicSets(): array
    {
        return [
            ToolDomain::Patients->value => [
                'searchPatients',
                'getPatientSummary',
                'patientCount',
            ],
            ToolDomain::Appointments->value => [
                'getTodayAppointments',
                'searchAppointments',
                'appointmentCount',
            ],
            ToolDomain::Sessions->value => [
                'getLastSession',
                'getSessionSummary',
            ],
            ToolDomain::Exercises->value => [
                'searchExercises',
                'getExercise',
                'exerciseCount',
            ],
            ToolDomain::Statistics->value => [
                'getPracticeStats',
                'attendanceRate',
                'caseCount',
            ],
            ToolDomain::Reports->value => [
                'getProgressSummary',
            ],
            ToolDomain::Account->value => [
                'getSubscription',
                'getIncomeSummary',
            ],
            ToolDomain::General->value => ToolDomainManifest::tools(ToolDomain::General),
        ];
    }

    /**
     * @return list<string>
     */
    public static function tools(ToolDomain $domain, ToolProfile $profile): array
    {
        if ($profile === ToolProfile::Detailed) {
            return ToolDomainManifest::tools($domain);
        }

        return self::basicSets()[$domain->value] ?? ToolDomainManifest::tools($domain);
    }
}
