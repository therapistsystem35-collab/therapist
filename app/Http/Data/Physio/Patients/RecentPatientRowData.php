<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Patients;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\DTO\Patient\RecentPatientData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/physio/recent-patients: one recently opened patient, newest first. */
#[MapOutputName(SnakeCaseMapper::class)]
final class RecentPatientRowData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $initials,
        public ?string $fileNo,
    ) {}

    public static function forPatient(RecentPatientData $patient): self
    {
        return new self(
            id: EncryptedId::encode($patient->id),
            name: $patient->displayName,
            initials: $patient->initials,
            fileNo: $patient->fileNo,
        );
    }
}
