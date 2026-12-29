<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use Spatie\LaravelData\Data;

/** One session on the pain chart. */
final class PainProgressionPointData extends Data
{
    public function __construct(
        public string $label,
        public int $ordinal,
        public ?int $before,
        public ?int $after,
        public ?string $progression,
    ) {}
}
