<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Events\System;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Enums\NotificationType;
use App\Domains\Notifications\Enums\System\SystemNotificationType;

final class SubscriptionStatusChanged implements NotifiableEvent
{
    public function __construct(
        public readonly SystemNotificationType $type,
        public readonly int $therapistUserId,
        public readonly int $fromUserId,
        public readonly string $therapistName,
        public readonly ?string $expiresAt,
    ) {}

    public function getType(): NotificationType
    {
        return $this->type;
    }

    public function getContextUserId(): int
    {
        return $this->therapistUserId;
    }

    public function getFromUserId(): int
    {
        return $this->fromUserId;
    }

    public function getPayload(): array
    {
        return [
            'therapist_name' => $this->therapistName,
            'expires_at'     => $this->expiresAt,
        ];
    }
}
