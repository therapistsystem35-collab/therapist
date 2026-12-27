<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Patients;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The guardian edit form. */
#[MapOutputName(SnakeCaseMapper::class)]
final class GuardianEditData extends Data
{
    public function __construct(
        public string $firstName,
        public string $lastName,
        public string $phone,
        public string $relationship,
    ) {}
}
