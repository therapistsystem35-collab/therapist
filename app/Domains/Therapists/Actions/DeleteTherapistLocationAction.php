<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Therapists\Services\TherapistLocationService;
use App\Domains\Therapists\Models\TherapistLocation;

class DeleteTherapistLocationAction
{
    public function __construct(
        private readonly TherapistLocationService $service,
    ) {}

    public function execute(TherapistLocation $location): void
    {
        $this->service->delete($location);
    }
}
