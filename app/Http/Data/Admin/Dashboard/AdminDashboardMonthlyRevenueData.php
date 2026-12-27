<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Dashboard;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** This month's revenue against last month. */
#[MapName(SnakeCaseMapper::class)]
final class AdminDashboardMonthlyRevenueData extends Data
{
    public function __construct(
        public int|float $currentAmount,
        public int|float $priorAmount,
        public string $currentLabel,
        public string $priorLabel,
        public bool $hasPriorData,
        // TODO only null seen
        public mixed $changeLabel,
        public bool $changePositive,
    ) {}
}
