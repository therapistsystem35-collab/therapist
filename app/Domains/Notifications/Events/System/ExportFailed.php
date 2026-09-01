<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Events\System;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Enums\NotificationType;
use App\Domains\Notifications\Enums\System\SystemNotificationType;

final class ExportFailed implements NotifiableEvent
{
    public function __construct(
        public readonly int $requestedByUserId,
        public readonly int $fromUserId,
        public readonly string $therapistName,
        public readonly string $reason,
        public readonly ?string $exportLabel = null,
    ) {}

    public function getType(): NotificationType
    {
        return SystemNotificationType::EXPORT_FAILED;
    }

    public function getContextUserId(): int
    {
        return $this->requestedByUserId;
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
            'therapist_name' => $this->therapistName,
            'reason' => $this->reason,
            'export_label' => $this->exportLabel,
        ];
    }
}
