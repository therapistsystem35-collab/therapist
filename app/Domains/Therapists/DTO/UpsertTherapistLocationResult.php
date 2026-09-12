<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

use App\Domains\Therapists\Models\TherapistLocation;

readonly class UpsertTherapistLocationResult
{
    public function __construct(
        public TherapistLocation $location,
        public bool $wasCreated,
    ) {}
}
