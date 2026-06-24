<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

final readonly class ResendTherapistActivationData
{
    public function __construct(
        public int $therapistId,
        public int $actorUserId,
    ) {}
}
