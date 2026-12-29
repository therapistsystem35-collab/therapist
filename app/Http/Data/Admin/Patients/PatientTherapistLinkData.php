<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Patients;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One of the therapists the account is a patient of. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PatientTherapistLinkData extends Data
{
    public function __construct(
        public ?string $id,
        public string $name,
        public ?string $type,
        public ?string $plan,
        public string $fileNo,
        public ?string $firstVisit,
    ) {}
}
