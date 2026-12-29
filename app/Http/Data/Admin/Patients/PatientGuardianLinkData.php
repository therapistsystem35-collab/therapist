<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Patients;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A guardian of the patient. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PatientGuardianLinkData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $phoneDisplay,
        public ?string $email,
        public string $relationship,
        /** How many patients this guardian looks after. */
        public int $activePatientCount,
        public bool $hasClaimedAccount,
        public GuardianEditData $edit,
    ) {}
}
