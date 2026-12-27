<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The Exam tab: inspection and palpation text, and whether a ROM grid was recorded. */
#[MapOutputName(SnakeCaseMapper::class)]
final class CasePhysicalExamData extends Data
{
    public function __construct(
        public ?string $inspection,
        public ?string $palpation,
        public bool $romStrengthRecorded,
        public bool $hasAnyData,
    ) {}
}
