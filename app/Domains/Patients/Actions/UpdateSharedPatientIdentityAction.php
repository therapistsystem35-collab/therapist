<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions;

use App\Domains\Patients\DTO\Patient\UpdateSharedPatientIdentityData;
use App\Domains\Patients\Interface\Services\IPatientIdentityService;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\NameCasing;

final class UpdateSharedPatientIdentityAction
{
    public function __construct(
        private readonly IPatientIdentityService $patientIdentityService,
    ) {}

    public function execute(
        int $userId,
        UpdateSharedPatientIdentityData $data,
        int $actorUserId,
        string $actorRole,
    ): User {
        $data = new UpdateSharedPatientIdentityData(
            firstName: NameCasing::format($data->firstName),
            lastName: NameCasing::format($data->lastName),
            middleName: NameCasing::format($data->middleName),
            dateOfBirth: $data->dateOfBirth,
            gender: $data->gender,
            phone: $data->phone,
            email: $data->email,
            nationality: $data->nationality,
            bloodType: $data->bloodType,
            address: $data->address,
        );

        return $this->patientIdentityService->updateSharedIdentity(
            $userId,
            $data,
            $actorUserId,
            $actorRole,
        );
    }
}
