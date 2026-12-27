<?php

declare(strict_types=1);

namespace App\Http\Data\Shared;

use Spatie\LaravelData\Data;

/** A select option: the value sent back and its label. */
final class OptionData extends Data
{
    public function __construct(
        public string $value,
        public string $label,
    ) {}
}
