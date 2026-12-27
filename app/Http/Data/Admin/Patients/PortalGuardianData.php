<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Patients;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The guardian the activation message goes to. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PortalGuardianData extends Data
{
    public function __construct(
        public string $name,
        public ?string $relationship,
        public ?string $phoneDisplay,
    ) {}
}
