<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Patients;

use Spatie\LaravelData\Data;

/** An existing account matching the add-patient form. */
final class AdminPatientSearchHitData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $initials,
        public ?string $phone,
        public ?string $email,
        public ?string $dob,
    ) {}
}
