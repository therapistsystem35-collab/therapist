<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

final readonly class PhysioPatientListFilterData
{
    public function __construct(
        public ?string $search = null,
        public ?string $caseStatusFilter = null,
        public ?string $accountStatusFilter = null,
        public ?string $practiceTypeFilter = null,
    ) {}
}
