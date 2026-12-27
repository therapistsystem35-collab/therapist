<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\PatientRecord;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** PUT …/subjective/overview, not saved: the new number belongs to a guardian, so the therapist confirms first. */
#[MapOutputName(SnakeCaseMapper::class)]
final class SubjectiveHandoffAnswerData extends Data
{
    public function __construct(
        public SubjectiveHandoffData $handoff,
        /** @var false */
        public bool $saved = false,
        /** @var true */
        public bool $requiresHandoffConfirmation = true,
    ) {}
}
