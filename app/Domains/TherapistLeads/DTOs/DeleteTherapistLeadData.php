<?php

declare(strict_types=1);

namespace App\Domains\TherapistLeads\DTOs;

final readonly class DeleteTherapistLeadData
{
    public function __construct(
        public int $leadId,
    ) {}
}
