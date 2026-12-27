<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\PatientRecord;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\MedicationHistory;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One medication, current or past. */
#[MapOutputName(SnakeCaseMapper::class)]
final class MedicationHistoryData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $dosage,
        public ?string $frequency,
        /** Y-m-d */
        public ?string $startDate,
        /** Y-m-d */
        public ?string $endDate,
        public ?string $startLabel,
        public ?string $endLabel,
    ) {}

    public static function forRow(MedicationHistory $row): self
    {
        return new self(
            id: EncryptedId::encode((int) $row->id),
            name: (string) $row->medicationm_name,
            dosage: $row->dosage,
            frequency: $row->frequency,
            startDate: HistoryDate::value($row->start_date),
            endDate: HistoryDate::value($row->end_date),
            startLabel: HistoryDate::label($row->start_date),
            endLabel: HistoryDate::label($row->end_date),
        );
    }
}
