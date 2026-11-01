<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

use App\Domains\Automation\Enums\WhatsAppDeferralReason;
use App\Domains\Automation\Exceptions\WhatsAppSendDeferred;

/**
 * Seconds until a deferred send tries again. A budget deferral waits for the time the budget
 * named, plus jitter that widens with each deferral (up to MAX_BUDGET_JITTER_SECONDS), so a held
 * batch spreads out instead of coming back all in the same second. A Meta throttle doubles from
 * its base on each retry up to its cap, plus up to one base of jitter.
 */
final class WhatsAppBackoff
{
    private const int MAX_BUDGET_JITTER_SECONDS = 30;

    public static function delay(WhatsAppSendDeferred $deferred, int $throttleRetries, int $deferrals = 0): int
    {
        if (! $deferred->reason->isMetaThrottle()) {
            return max(1, $deferred->retryAfterSeconds) + random_int(0, min(self::MAX_BUDGET_JITTER_SECONDS, 1 + max(0, $deferrals)));
        }

        $config = $deferred->reason === WhatsAppDeferralReason::MetaPairRate ? 'whatsapp.meta_pair_backoff' : 'whatsapp.meta_backoff';
        $base = max(1, (int) config($config.'.base_seconds'));
        $max = max($base, (int) config($config.'.max_seconds'));
        $exponent = max(0, $throttleRetries - 1);

        return min($max, $base * (2 ** min($exponent, 20))) + random_int(0, $base);
    }
}
