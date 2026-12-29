<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Portal;

use Spatie\LaravelData\Data;

/** A person the account can act for (itself, or a ward), for the person picker. */
final class HomePersonData extends Data
{
    public function __construct(
        public string $key,
        public string $name,
        public bool $self,
        public string $patientId,
    ) {}
}
