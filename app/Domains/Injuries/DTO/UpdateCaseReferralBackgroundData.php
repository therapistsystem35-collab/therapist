<?php

declare(strict_types=1);

namespace App\Domains\Injuries\DTO;

final readonly class UpdateCaseReferralBackgroundData
{
    public function __construct(
        public ?string $referredByDr,
        public ?string $dateOfReferral,
        public ?string $chiefComplaint,
        public ?string $pastMedicalHistory,
        public ?string $generalHealthStatus,
        public ?string $activitiesPersonal,
        public ?string $activitiesWork,
        public ?string $activitiesLeisure,
        public ?string $activitiesDevices,
        public ?string $referralDiagnosis,
        public ?string $familyHistory,
        public ?string $referralMedication,
    ) {}
}
