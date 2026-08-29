<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\Interface\Services\ITherapistService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Support\NameCasing;

class CreateTherapistAction
{
    public function __construct(
        private readonly ITherapistService $therapistService,
    ) {}

    public function execute(CreateTherapistDTO $dto): TherapistProfile
    {
        return $this->therapistService->createTherapist(new CreateTherapistDTO(
            firstName: NameCasing::format($dto->firstName) ?? $dto->firstName,
            middleName: NameCasing::format($dto->middleName),
            lastName: NameCasing::format($dto->lastName) ?? $dto->lastName,
            email: $dto->email,
            type: $dto->type,
            licenseNb: $dto->licenseNb,
            phone: $dto->phone,
            dateOfBirth: $dto->dateOfBirth,
            clinicAddress: $dto->clinicAddress,
            planId: $dto->planId,
            durationMonths: $dto->durationMonths,
            durationDays: $dto->durationDays,
            discountId: $dto->discountId,
            password: $dto->password,
            customDurationMonths: $dto->customDurationMonths,
            customDiscountPercent: $dto->customDiscountPercent,
        ));
    }
}
