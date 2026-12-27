<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\PatientRecord;

use Spatie\LaravelData\Data;

/** Where the subjective page's header links go. */
final class SubjectiveLinksData extends Data
{
    public function __construct(
        public string $profile,
        public string $appointments,
    ) {}
}
