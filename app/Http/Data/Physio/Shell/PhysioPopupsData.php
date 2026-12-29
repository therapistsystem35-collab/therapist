<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Shell;

use App\Domains\Subscriptions\DTO\ExpiryNoticeData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/physio/popups: which one-off popups the physio shell shows. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PhysioPopupsData extends Data
{
    public function __construct(
        public bool $referralGift,
        public ?ExpiryNoticeViewData $expiryNotice,
        public bool $dailyBriefingSeenToday,
    ) {}

    /**
     * @param  array{referral_gift: bool, expiry_notice: ?ExpiryNoticeData, daily_briefing_seen_today: bool}  $state
     */
    public static function forState(array $state): self
    {
        return new self(
            referralGift: $state['referral_gift'],
            expiryNotice: ExpiryNoticeViewData::forNotice($state['expiry_notice']),
            dailyBriefingSeenToday: $state['daily_briefing_seen_today'],
        );
    }
}
