<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Support;

use App\Domains\Injuries\DTO\UpdateCaseData;
use App\Domains\Injuries\Models\Injury;

final class CaseUpdateDataBuilder
{
    /**
     * Build an UpdateCaseData DTO from an existing Injury model, applying optional field overrides.
     *
     * @param  array<string, mixed>  $overrides
     */
    public static function fromInjury(Injury $case, array $overrides = []): UpdateCaseData
    {
        return new UpdateCaseData(
            title: array_key_exists('title', $overrides) ? $overrides['title'] : $case->title,
            diagnose: array_key_exists('diagnose', $overrides) ? $overrides['diagnose'] : $case->diagnose,
            injuryType: array_key_exists('injuryType', $overrides) ? $overrides['injuryType'] : $case->injury_type,
            bodyArea: array_key_exists('bodyArea', $overrides) ? $overrides['bodyArea'] : $case->body_area,
            severity: array_key_exists('severity', $overrides) ? $overrides['severity'] : $case->severity,
            cause: array_key_exists('cause', $overrides) ? $overrides['cause'] : $case->cause,
            injuryDate: array_key_exists('injuryDate', $overrides)
                ? $overrides['injuryDate']
                : $case->injury_date?->format('Y-m-d'),
            notes: array_key_exists('notes', $overrides) ? $overrides['notes'] : $case->notes,
            status: array_key_exists('status', $overrides) ? $overrides['status'] : $case->status,
            endDate: array_key_exists('endDate', $overrides)
                ? $overrides['endDate']
                : $case->end_date?->format('Y-m-d'),
            dischargeSummary: array_key_exists('dischargeSummary', $overrides)
                ? $overrides['dischargeSummary']
                : $case->discharge_summary,
        );
    }
}
