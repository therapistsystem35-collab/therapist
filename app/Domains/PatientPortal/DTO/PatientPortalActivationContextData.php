<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\DTO;

final readonly class PatientPortalActivationContextData
{
    public function __construct(
        public bool $showSection,
        public string $patientDisplayName,
        public string $phone,
        public string $recipientLabel,
        public bool $usesGuardianPhone,
        public ?string $lastSentAtIso,
        public bool $hasPriorSend = false,
        public ?string $guardianName = null,
        public ?string $guardianRelationship = null,
        public ?string $guardianPhone = null,
    ) {}
}
