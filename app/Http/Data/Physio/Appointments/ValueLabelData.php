<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use Spatie\LaravelData\Data;

/** One option of a select: the value sent back and its label. */
final class ValueLabelData extends Data
{
    public function __construct(
        public string $value,
        public string $label,
    ) {}
}
