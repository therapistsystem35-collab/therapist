<?php

declare(strict_types=1);

namespace App\Http\Data\Shared;

use Spatie\LaravelData\Data;

/** A choice named by a key. */
final class KeyLabelData extends Data
{
    public function __construct(
        public string $key,
        public string $label,
    ) {}
}
