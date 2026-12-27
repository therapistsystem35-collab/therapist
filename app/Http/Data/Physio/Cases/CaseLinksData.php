<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use Spatie\LaravelData\Data;

/** Where the case page's links go. */
final class CaseLinksData extends Data
{
    public function __construct(
        public string $profile,
        public string $documents,
        public string $patients,
    ) {}
}
