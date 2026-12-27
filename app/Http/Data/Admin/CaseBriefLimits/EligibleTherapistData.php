<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\CaseBriefLimits;

use Spatie\LaravelData\Data;

/** A therapist the add form can pick: "Name · email". */
final class EligibleTherapistData extends Data
{
    public function __construct(
        public string $id,
        public string $label,
    ) {}
}
