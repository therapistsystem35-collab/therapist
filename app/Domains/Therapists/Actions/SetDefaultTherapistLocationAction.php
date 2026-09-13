<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Therapists\Services\TherapistLocationService;
use App\Domains\Therapists\Models\TherapistLocation;

class SetDefaultTherapistLocationAction
{
    public function __construct(
        private readonly TherapistLocationService $service,
    ) {}

    public function execute(TherapistLocation $location): TherapistLocation
    {
        return $this->service->setDefault($location);
    }
}
