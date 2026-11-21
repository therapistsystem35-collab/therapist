<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Interface\Support;

use App\Domains\Therapists\Models\TherapistLocation;

/**
 * The one place that decides which map link patients receive for a clinic
 * location. Every patient-facing surface goes through here.
 */
interface IClinicLocationLinkResolver
{
    /**
     * Stored link, else a URL generated from the coordinates, else null.
     */
    public function patientFacingUrl(?TherapistLocation $location): ?string;
}
