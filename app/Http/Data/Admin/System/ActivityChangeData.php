<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\System;

use Spatie\LaravelData\Data;

/** A field an activity changed. */
final class ActivityChangeData extends Data
{
    public function __construct(
        public string $label,
        public string $before,
        public string $after,
    ) {}
}
