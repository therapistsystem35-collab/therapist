<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Therapists\Interface\Services\ITherapistLocationService;
use App\Domains\Therapists\Models\TherapistLocation;

class SetDefaultTherapistLocationAction
{
    public function __construct(
        private readonly ITherapistLocationService $service,
    ) {}

    public function execute(TherapistLocation $location): TherapistLocation
    {
        return $this->service->setDefault($location);
    }
}
