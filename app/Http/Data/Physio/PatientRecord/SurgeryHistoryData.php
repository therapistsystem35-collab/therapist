<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\PatientRecord;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\SurgicalHistory;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One past surgery. */
#[MapOutputName(SnakeCaseMapper::class)]
final class SurgeryHistoryData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        /** Y-m-d */
        public ?string $date,
        public ?string $dateLabel,
        public ?string $hospital,
        public ?string $surgeon,
        public ?string $notes,
    ) {}

    public static function forRow(SurgicalHistory $row): self
    {
        return new self(
            id: EncryptedId::encode((int) $row->id),
            name: (string) $row->surgery_name,
            date: HistoryDate::value($row->surgery_date),
            dateLabel: HistoryDate::label($row->surgery_date),
            hospital: $row->hospital,
            surgeon: $row->surgeon,
            notes: $row->notes,
        );
    }
}
