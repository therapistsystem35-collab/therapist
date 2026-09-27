<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\DTO;

use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;

final readonly class TherapistLeadFilterData
{
    public function __construct(
        public ?string $search = null,
        public ?TherapistLeadStatus $status = null,
        public ?TherapistLeadSource $source = null,
        public bool $overdueOnly = false,
    ) {}
}
