<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Dashboard;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A line of the recent activity feed. */
#[MapName(SnakeCaseMapper::class)]
final class AdminDashboardRecentActivityItemData extends Data
{
    public function __construct(
        public string $text,
        public string $meta,
        public string $time,
        public string $badgeLabel,
        public string $badgeVariant,
    ) {}
}
