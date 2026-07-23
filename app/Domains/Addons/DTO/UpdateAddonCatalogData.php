<?php

declare(strict_types=1);

namespace App\Domains\Addons\DTO;

final readonly class UpdateAddonCatalogData
{
    public function __construct(
        public int $catalogId,
        public float $price,
        public bool $isActive,
    ) {}
}
