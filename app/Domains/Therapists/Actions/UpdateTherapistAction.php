<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Interface\Services\ITherapistService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Support\NameCasing;

class UpdateTherapistAction
{
    public function __construct(
        private readonly ITherapistService $therapistService,
    ) {}

    public function execute(int $therapistId, UpdateTherapistDTO $dto): TherapistProfile
    {
        return $this->therapistService->updateTherapist($therapistId, new UpdateTherapistDTO(
            firstName: NameCasing::format($dto->firstName),
            middleName: NameCasing::format($dto->middleName),
            lastName: NameCasing::format($dto->lastName),
            email: $dto->email,
            password: $dto->password,
            type: $dto->type,
            licenseNb: $dto->licenseNb,
            phone: $dto->phone,
            dateOfBirth: $dto->dateOfBirth,
            clinicAddress: $dto->clinicAddress,
            planId: $dto->planId,
            durationMonths: $dto->durationMonths,
        ));
    }
}
