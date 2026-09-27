<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

final readonly class ReorderPinnedPatientsData
{
    /**
     * @param  list<int>  $orderedPatientIds
     */
    public function __construct(
        public int $therapistUserId,
        public array $orderedPatientIds,
    ) {}
}
