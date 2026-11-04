<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

final readonly class SetTherapistPatientIdentityPermissionData
{
    public function __construct(
        public int $therapistProfileId,
        public bool $enabled,
        public ?int $actorUserId,
    ) {}
}
