<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A filled case field the ICF chart can prefill from (App\Domains\Injuries\Support\IcfPrefillSources). */
#[MapOutputName(SnakeCaseMapper::class)]
final class IcfSourceData extends Data
{
    public function __construct(
        public string $key,
        /** The box it prefills. */
        public string $box,
        public string $value,
        /** pain_map only: the number of pain points. */
        public ?int $count,
    ) {}
}
