<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

final readonly class AdminPatientFilterData
{
    public function __construct(
        public ?string $search = null,
        public ?string $therapistSearch = null,
        public ?string $caseStatusFilter = null,
        public ?string $accountStatusFilter = null,
    ) {}
}
