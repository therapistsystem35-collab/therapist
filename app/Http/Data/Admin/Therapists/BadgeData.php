<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Therapists;

use Spatie\LaravelData\Data;

/** A label with its badge colour. */
final class BadgeData extends Data
{
    public function __construct(
        public string $label,
        public string $variant,
    ) {}
}
