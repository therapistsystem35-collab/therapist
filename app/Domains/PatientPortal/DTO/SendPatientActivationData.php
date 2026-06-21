<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\DTO;

final readonly class SendPatientActivationData
{
    public function __construct(
        public int $patientId,
        public string $phone,
        public int $actorUserId,
    ) {}
}
