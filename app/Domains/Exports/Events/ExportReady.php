<?php

declare(strict_types=1);

namespace App\Domains\Exports\Events;

use App\Domains\Exports\Models\GeneratedExport;
use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Contracts\ProvidesNotificationMetadata;
use App\Domains\Notifications\Enums\NotificationType;
use App\Domains\Notifications\Enums\System\SystemNotificationType;

final class ExportReady implements NotifiableEvent, ProvidesNotificationMetadata
{
    public function __construct(
        public readonly GeneratedExport $export,
    ) {}

    public function getType(): NotificationType
    {
        return SystemNotificationType::EXPORT_READY;
    }

    public function getContextUserId(): int
    {
        return (int) $this->export->user_id;
    }

    public function getFromUserId(): int
    {
        return (int) $this->export->user_id;
    }

    public function getPayload(): array
    {
        return [
            'file_name' => (string) $this->export->file_name,
        ];
    }

    public function getMetadata(): array
    {
        return [
            'export_uuid' => (string) $this->export->uuid,
            'file_name' => (string) $this->export->file_name,
            'expires_at' => $this->export->expires_at?->toIso8601String(),
        ];
    }
}
