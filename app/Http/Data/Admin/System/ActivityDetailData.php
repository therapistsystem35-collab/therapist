<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\System;

use Spatie\LaravelData\Data;

/** A labelled fact of an activity. */
final class ActivityDetailData extends Data
{
    public function __construct(
        public string $label,
        public string $value,
    ) {}
}
