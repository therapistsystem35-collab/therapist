<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\PatientRecord;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\PreviousRehabilation;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One earlier course of rehabilitation. */
#[MapOutputName(SnakeCaseMapper::class)]
final class RehabHistoryData extends Data
{
    public function __construct(
        public string $id,
        public string $condition,
        public ?string $treatmentType,
        public ?string $duration,
        public ?string $clinic,
        public ?string $notes,
    ) {}

    public static function forRow(PreviousRehabilation $row): self
    {
        return new self(
            id: EncryptedId::encode((int) $row->id),
            condition: (string) $row->condition,
            treatmentType: $row->treatment_type,
            duration: $row->duration,
            clinic: $row->clinic,
            notes: $row->notes,
        );
    }
}
