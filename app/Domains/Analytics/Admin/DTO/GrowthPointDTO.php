<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\DTO;

final readonly class GrowthPointDTO
{
    public function __construct(
        public string $label,
        public string $bucketKey,
        public int $count,
    ) {}
}
