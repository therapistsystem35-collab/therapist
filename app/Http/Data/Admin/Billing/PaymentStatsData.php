<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Billing;

use App\Domains\Subscriptions\Support\PlatformMoney;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The billing totals over every payment. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PaymentStatsData extends Data
{
    public function __construct(
        public string $totalPaidFormatted,
        public int $paidCount,
        public int $failedCount,
        public int $outstandingCount,
    ) {}

    /** @param  array<string, mixed>  $stats  AdminBillingService::statsGlobal() */
    public static function forStats(array $stats): self
    {
        return new self(
            totalPaidFormatted: PlatformMoney::format((float) $stats['total_paid'], 'USD'),
            paidCount: (int) $stats['paid_count'],
            failedCount: (int) $stats['failed_count'],
            outstandingCount: (int) $stats['outstanding_count'],
        );
    }
}
