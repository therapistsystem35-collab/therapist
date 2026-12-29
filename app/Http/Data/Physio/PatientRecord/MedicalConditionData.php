<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\PatientRecord;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\MedicalHistory;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A chronic condition or an allergy (both live in medical_histories). */
#[MapOutputName(SnakeCaseMapper::class)]
final class MedicalConditionData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        /** Y-m-d */
        public ?string $since,
        public ?string $sinceLabel,
        public ?string $notes,
    ) {}

    public static function forRow(MedicalHistory $row, string $name): self
    {
        return new self(
            id: EncryptedId::encode((int) $row->id),
            name: $name,
            since: HistoryDate::value($row->since),
            sinceLabel: HistoryDate::label($row->since),
            notes: $row->notes,
        );
    }
}
