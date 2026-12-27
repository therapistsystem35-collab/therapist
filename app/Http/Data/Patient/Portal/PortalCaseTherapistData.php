<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Portal;

use Spatie\LaravelData\Data;

/** Who treats the case, and the relationship to go back to. */
final class PortalCaseTherapistData extends Data
{
    public function __construct(
        public ?string $name,
        public string $encryptedPatientId,
    ) {}
}
