<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

class FilterTherapistsDTO
{
    public function __construct(
        public readonly ?string $search = null,
        public readonly ?string $status = null,
        public readonly ?int $planId = null,
        public readonly ?string $endingWithin = null,
        public readonly ?string $planState = null,
    ) {}
}
