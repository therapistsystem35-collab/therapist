<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Patients;

use App\Domains\Patients\DTO\Patient\PatientHardDeleteSummary;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/admin/patients/{patient}/deletion: what deleting the patient would remove. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PatientDeletionData extends Data
{
    /**
     * @param  list<string>  $lines  "2 cases", "10 sessions", …
     */
    public function __construct(
        public array $lines,
        /** The patient is a guardian of others: the admin must confirm. */
        public bool $requiresGuardianAck,
        public PatientDeleteCountsData $summary,
    ) {}

    public static function forSummary(PatientHardDeleteSummary $summary): self
    {
        $payload = $summary->toArray();
        unset($payload['user_id']);

        return new self($summary->toSummaryLines(), $summary->isGuardianOfOthers(), PatientDeleteCountsData::from($payload));
    }
}
