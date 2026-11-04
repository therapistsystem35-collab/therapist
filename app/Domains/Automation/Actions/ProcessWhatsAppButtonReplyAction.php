<?php

declare(strict_types=1);

namespace App\Domains\Automation\Actions;

use App\Domains\Automation\Events\WhatsAppButtonReplied;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Interface\Repositories\IWhatsAppOrphanEventRepository;
use App\Domains\Automation\Models\WhatsAppOrphanEvent;
use Carbon\CarbonImmutable;

/**
 * An inbound message that is a tap on one of our buttons (it answers a message of ours and carries
 * a button label or payload) is counted on the message's outbound row and raises
 * WhatsAppButtonReplied, for the domain that sent the message.
 * Anything else is left to HandleInboundWhatsAppMessageAction.
 */
final class ProcessWhatsAppButtonReplyAction
{
    public function __construct(
        private readonly IOutboundMessageRepository $messages,
        private readonly IWhatsAppOrphanEventRepository $orphans,
    ) {}

    public function execute(string $replyId, int $timestamp, ?string $contextWamid, ?string $text, ?string $payload): void
    {
        if ($contextWamid === null || ($text === null && $payload === null)) {
            return;
        }

        $at = $timestamp > 0
            ? CarbonImmutable::createFromTimestamp($timestamp)->setTimezone((string) config('app.timezone'))
            : CarbonImmutable::now();
        $label = $text ?? $payload;

        // The outbound log counts every tap; a message it has no row for yet takes it later.
        if (! $this->messages->recordButtonTap($contextWamid, $label, $at)) {
            $this->orphans->store($contextWamid, WhatsAppOrphanEvent::TYPE_BUTTON, $at, hash('sha256', 'button|'.$replyId), ['button_text' => $label]);
            $this->messages->applyOrphanEvents($contextWamid);
        }

        WhatsAppButtonReplied::dispatch($contextWamid, $replyId, $text, $payload, $at);
    }
}
