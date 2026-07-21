<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO;

final readonly class TransferGuardianPortalAccessData
{
    public function __construct(
        public int $guardianPatientId,
        public int $actorUserId,
        public string $patientPhone,
    ) {}
}
