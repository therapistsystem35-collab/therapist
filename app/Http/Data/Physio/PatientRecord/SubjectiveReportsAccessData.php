<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\PatientRecord;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Whether the patient let the therapist see their reports, and whether the request can be sent again. */
#[MapOutputName(SnakeCaseMapper::class)]
final class SubjectiveReportsAccessData extends Data
{
    public function __construct(
        public string $label,
        public bool $canResend,
    ) {}
}
