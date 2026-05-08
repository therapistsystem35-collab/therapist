<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Therapists\Interface\Services\ITherapistService;

class ToggleTherapistStatusAction
{
    public function __construct(
        private readonly ITherapistService $therapistService,
    ) {}

    public function execute(int $therapistId, bool $isActive): void
    {
        $this->therapistService->toggleTherapistStatus($therapistId, $isActive);
    }
}
