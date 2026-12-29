<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One template assigned to a case or a session: whether it is filled, and when. */
#[MapOutputName(SnakeCaseMapper::class)]
final class CaseTemplateEntryData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public bool $filled,
        public ?string $assignedAtLabel,
        public ?string $filledAtLabel,
    ) {}
}
