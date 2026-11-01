<?php

declare(strict_types=1);

namespace App\Domains\Automation\Enums;

/**
 * Why a send was held back. Budget reasons wait for the time the budget names. Meta throttle
 * reasons back off exponentially and are capped by whatsapp.meta_throttle_max_deferrals.
 */
enum WhatsAppDeferralReason: string
{
    case WindowSecond = 'window_second';
    case WindowMinute = 'window_minute';
    case WindowHour = 'window_hour';
    case RecipientGap = 'recipient_gap';
    case RecipientDaily = 'recipient_daily';
    case RecipientsPause = 'recipients_95';
    case Cooldown = 'cooldown';
    case MetaThroughput = 'meta_throughput';
    case MetaPairRate = 'meta_pair_rate';

    public function isMetaThrottle(): bool
    {
        return $this === self::MetaThroughput || $this === self::MetaPairRate;
    }
}
