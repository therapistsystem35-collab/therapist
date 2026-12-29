<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Dashboard;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** An open case waiting for its next session. */
#[MapOutputName(SnakeCaseMapper::class)]
final class DashboardFollowUpData extends Data
{
    public function __construct(
        public string $patientId,
        public string $caseId,
        public string $patientName,
        public string $initials,
        /** Null when the case has no title; the page shows the translated "Untitled case". */
        public ?string $caseTitle,
        /** DisplayDate::FORMAT, or null when the case has no session yet. */
        public ?string $lastSessionDate,
        public ?int $daysSinceLastSession,
    ) {}
}
