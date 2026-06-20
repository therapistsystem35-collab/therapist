<?php

declare(strict_types=1);

namespace App\Domains\Automation\Channels;

use App\Domains\Automation\DTO\SmsMessageData;
use RuntimeException;

/**
 * Stub — WhatsApp delivery is not yet implemented.
 * Wire this channel in a future task once the business WhatsApp account
 * and Twilio sender are provisioned.
 */
final class WhatsAppChannel
{
    public function send(SmsMessageData $data): void
    {
        throw new RuntimeException('WhatsApp channel not yet implemented');
    }
}
