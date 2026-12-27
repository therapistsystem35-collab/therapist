<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Shell;

use App\Domains\Subscriptions\DTO\ExpiryNoticeData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The plan-ending popup. */
#[MapOutputName(SnakeCaseMapper::class)]
final class ExpiryNoticeViewData extends Data
{
    public function __construct(
        public bool $showPlanGrace,
        public int $planGraceDaysRemaining,
        public string $subscriptionPath,
    ) {}

    public static function forNotice(?ExpiryNoticeData $notice): ?self
    {
        return $notice === null ? null : new self(
            showPlanGrace: $notice->showPlanGrace,
            planGraceDaysRemaining: $notice->planGraceDaysRemaining,
            subscriptionPath: $notice->subscriptionPath,
        );
    }
}
