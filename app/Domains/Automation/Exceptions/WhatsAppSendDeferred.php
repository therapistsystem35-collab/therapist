<?php

declare(strict_types=1);

namespace App\Domains\Automation\Exceptions;

use App\Domains\Automation\DTO\WhatsAppFailedSend;
use App\Domains\Automation\Enums\WhatsAppDeferralReason;
use RuntimeException;
use Throwable;

/**
 * The send did not go out and should be tried again later: the shared budget is used up, or Meta
 * throttled it. Not a MessageDeliveryException, so no caller treats it as a failed delivery. Jobs
 * put a delayed copy back on their queue (DefersWhatsAppSends); synchronous callers queue the
 * message (SendOrQueueWhatsAppMessageAction).
 */
final class WhatsAppSendDeferred extends RuntimeException
{
    public function __construct(
        public readonly WhatsAppDeferralReason $reason,
        public readonly int $retryAfterSeconds = 0,
        public readonly ?WhatsAppFailedSend $failedSend = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            $retryAfterSeconds > 0
                ? "WhatsApp send deferred ({$reason->value}), retry in {$retryAfterSeconds}s."
                : "WhatsApp send deferred ({$reason->value}).",
            0,
            $previous,
        );
    }
}
