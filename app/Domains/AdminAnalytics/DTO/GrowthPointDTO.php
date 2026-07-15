<?php

declare(strict_types=1);

namespace App\Domains\AdminAnalytics\DTO;

final readonly class GrowthPointDTO
{
    public function __construct(
        public string $label,
        public string $bucketKey,
        public int $count,
    ) {}
}
