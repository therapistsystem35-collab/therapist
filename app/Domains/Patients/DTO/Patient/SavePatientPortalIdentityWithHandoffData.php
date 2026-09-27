<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

use App\Domains\Patients\Enums\PortalIdentitySaveMode;

final readonly class SavePatientPortalIdentityWithHandoffData
{
    /**
     * @param  array<string, mixed>|null  $overviewProfileAttributes  Patient-table attrs for overview mode (emergency/insurance).
     */
    public function __construct(
        public int $patientId,
        public int $userId,
        public int $actorUserId,
        public string $actorRole,
        public PortalIdentitySaveMode $mode,
        public bool $skipHandoffConfirm,
        public ?UpdateSharedPatientIdentityData $identity = null,
        public ?array $overviewProfileAttributes = null,
    ) {}
}
