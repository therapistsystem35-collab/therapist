<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\PatientProfile;

use Spatie\LaravelData\Data;

/** Where the profile's header links go. */
final class ProfileLinksData extends Data
{
    public function __construct(
        public string $appointments,
        public string $patients,
    ) {}
}
