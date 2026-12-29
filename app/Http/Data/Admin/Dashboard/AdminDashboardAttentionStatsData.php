<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Dashboard;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The counts that need an admin's attention. */
#[MapName(SnakeCaseMapper::class)]
final class AdminDashboardAttentionStatsData extends Data
{
    public function __construct(
        public int|float $expiredSubscriptions,
        public int|float $paymentAlerts,
        public int|float $highStorageUsers,
        public int|float $pendingActivations,
    ) {}
}
