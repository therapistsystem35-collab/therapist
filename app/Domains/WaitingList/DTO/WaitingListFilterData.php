<?php

declare(strict_types=1);

namespace App\Domains\WaitingList\DTO;

readonly class WaitingListFilterData
{
    public function __construct(
        public ?string $search = null,
    ) {}
}
