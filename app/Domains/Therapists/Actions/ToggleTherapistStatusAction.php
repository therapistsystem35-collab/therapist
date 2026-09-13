<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Therapists\Services\TherapistService;

class ToggleTherapistStatusAction
{
    public function __construct(
        private readonly TherapistService $therapistService,
    ) {}

    public function execute(int $therapistId, bool $isActive): void
    {
        $this->therapistService->toggleTherapistStatus($therapistId, $isActive);
    }
}
