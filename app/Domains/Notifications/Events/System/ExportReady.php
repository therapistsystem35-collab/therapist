<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Events\System;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Contracts\ProvidesNotificationMetadata;
use App\Domains\Notifications\Enums\NotificationType;
use App\Domains\Notifications\Enums\System\SystemNotificationType;

final class ExportReady implements NotifiableEvent, ProvidesNotificationMetadata
{
    public function __construct(
        public readonly int $requestedByUserId,
        public readonly int $fromUserId,
        public readonly string $therapistName,
        public readonly string $expiresAt,
        public readonly string $downloadUrl,
        public readonly ?string $expiresAtIso = null,
        public readonly ?string $exportLabel = null,
    ) {}

    public function getType(): NotificationType
    {
        return SystemNotificationType::EXPORT_READY;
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
            'expires_at' => $this->expiresAt,
            'export_label' => $this->exportLabel,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getMetadata(): array
    {
        return [
            'action_url' => $this->downloadUrl,
            'action_expires_at' => $this->expiresAtIso,
        ];
    }
}
