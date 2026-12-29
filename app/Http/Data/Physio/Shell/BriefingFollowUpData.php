<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Shell;

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\DTO\DailyBriefingFollowUpRow;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** An open case with no recent session, in the daily briefing. */
#[MapOutputName(SnakeCaseMapper::class)]
final class BriefingFollowUpData extends Data
{
    public function __construct(
        public string $patientName,
        public string $caseTitle,
        public ?int $daysSinceLastSession,
        public ?string $caseUrl,
    ) {}

    public static function forRow(DailyBriefingFollowUpRow $row): self
    {
        return new self(
            patientName: $row->patientName,
            caseTitle: $row->caseTitle,
            daysSinceLastSession: $row->daysSinceLastSession,
            caseUrl: $row->patientId > 0 && $row->caseId > 0
                ? '/physio-dashboard/patients/case?'.http_build_query([
                    'patient_id' => EncryptedId::encode($row->patientId),
                    'case_id' => EncryptedId::encode($row->caseId),
                ])
                : null,
        );
    }
}
