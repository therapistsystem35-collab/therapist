<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Patients;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Who made the account. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PatientAccountData extends Data
{
    public function __construct(
        public string $accountType,
        public ?string $createdBy,
    ) {}
}
