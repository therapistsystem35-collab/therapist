<?php

declare(strict_types=1);

namespace App\Domains\Automation\Actions;

use App\Domains\Automation\Events\WhatsAppButtonReplied;
use Carbon\CarbonImmutable;

/**
 * An inbound message that is a tap on one of our buttons (it answers a message of ours and carries
 * a button label or payload) raises WhatsAppButtonReplied, for the domain that sent the message.
 * Anything else is left to HandleInboundWhatsAppMessageAction.
 */
final class ProcessWhatsAppButtonReplyAction
{
    public function execute(string $replyId, int $timestamp, ?string $contextWamid, ?string $text, ?string $payload): void
    {
        if ($contextWamid === null || ($text === null && $payload === null)) {
            return;
        }

        WhatsAppButtonReplied::dispatch(
            $contextWamid,
            $replyId,
            $text,
            $payload,
            $timestamp > 0
                ? CarbonImmutable::createFromTimestamp($timestamp)->setTimezone((string) config('app.timezone'))
                : CarbonImmutable::now(),
        );
    }
}
