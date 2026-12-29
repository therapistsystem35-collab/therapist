<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Patients;

use Spatie\LaravelData\Data;

/** The therapist who owns this patient row (by therapist profile id). */
final class PatientOwnerData extends Data
{
    public function __construct(
        public ?string $id,
        public string $name,
    ) {}
}
