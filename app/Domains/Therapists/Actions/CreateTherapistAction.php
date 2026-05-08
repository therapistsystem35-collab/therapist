<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\Interface\Services\ITherapistService;
use App\Domains\Therapists\Models\TherapistProfile;

class CreateTherapistAction
{
    public function __construct(
        private readonly ITherapistService $therapistService,
    ) {}

    public function execute(CreateTherapistDTO $dto): TherapistProfile
    {
        return $this->therapistService->createTherapist($dto);
    }
}
