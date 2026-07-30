<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Events\System;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Enums\NotificationType;
use App\Domains\Notifications\Enums\System\SystemNotificationType;

final class BackupFailed implements NotifiableEvent
{
    public function __construct(
        public readonly int $adminUserId,
        public readonly int $fromUserId,
        public readonly string $reason,
    ) {}

    public function getType(): NotificationType
    {
        return SystemNotificationType::BACKUP_FAILED;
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
        return [
            'reason' => $this->reason,
        ];
    }
}
