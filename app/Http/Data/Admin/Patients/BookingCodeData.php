<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Patients;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The account's booking code (one for all therapists). Admin and the patient only, never a therapist. */
#[MapOutputName(SnakeCaseMapper::class)]
final class BookingCodeData extends Data
{
    public function __construct(
        public ?string $value,
        public bool $canRegenerate,
    ) {}
}
