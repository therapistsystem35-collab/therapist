<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO;

final readonly class AdminCreatePatientData
{
    public function __construct(
        public ?string $phone,
        public string $firstName,
        public string $lastName,
        public ?string $middleName,
        public string $dateOfBirth,
        public string $gender,
        public ?string $email,
        public ?int $therapistProfileId,
        public ?int $existingUserId,
    ) {}
}
