<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Portal;

use Spatie\LaravelData\Data;

/** The counts at the top of the patient home. */
final class HomeStatsData extends Data
{
    public function __construct(
        public int $therapists,
        public int $active,
        public int $files,
    ) {}
}
