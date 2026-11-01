<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Events\System;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Enums\NotificationType;
use App\Domains\Notifications\Enums\System\SystemNotificationType;

/**
 * An admin-only alert about the WhatsApp sender: recipients near Meta's daily limit, quality
 * dropping, the limit changing, or an account event. The payload holds counts, ratings and event
 * names only, never a number or a hash.
 */
final class WhatsAppAdminAlert implements NotifiableEvent
{
    /**
     * @param  array<string, string|int>  $details
     */
    public function __construct(
        public readonly SystemNotificationType $type,
        public readonly int $adminUserId,
        public readonly int $fromUserId,
        public readonly array $details = [],
    ) {}

    public function getType(): NotificationType
    {
        return $this->type;
    }

    public function getContextUserId(): int
    {
        return $this->adminUserId;
    }

    public function getFromUserId(): int
    {
        return $this->fromUserId;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPayload(): array
    {
        return $this->details;
    }
}
