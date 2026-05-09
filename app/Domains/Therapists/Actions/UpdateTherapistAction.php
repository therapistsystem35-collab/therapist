<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Interface\Services\ITherapistService;
use App\Domains\Therapists\Models\TherapistProfile;

class UpdateTherapistAction
{
    public function __construct(
        private readonly ITherapistService $therapistService,
    ) {}

    public function execute(int $therapistId, UpdateTherapistDTO $dto): TherapistProfile
    {
        return $this->therapistService->updateTherapist($therapistId, $dto);
    }
}
