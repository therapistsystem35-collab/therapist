<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Portal;

use Spatie\LaravelData\Data;

/** The ward named on the home greeting of a guardian account. */
final class HomeGuardianData extends Data
{
    public function __construct(
        public string $firstName,
    ) {}
}
