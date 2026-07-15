<?php

declare(strict_types=1);

namespace App\Domains\Exports\Events;

use App\Domains\Exports\Models\GeneratedExport;
use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Contracts\ProvidesNotificationMetadata;
use App\Domains\Notifications\Enums\NotificationType;
use App\Domains\Notifications\Enums\System\SystemNotificationType;

final class ExportFailed implements NotifiableEvent, ProvidesNotificationMetadata
{
    public function __construct(
        public readonly GeneratedExport $export,
    ) {}

    public function getType(): NotificationType
    {
        return SystemNotificationType::EXPORT_FAILED;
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
            'error_message' => (string) ($this->export->error_message ?? 'Export generation failed.'),
        ];
    }

    public function getMetadata(): array
    {
        return [
            'export_uuid' => (string) $this->export->uuid,
            'file_name' => (string) ($this->export->file_name ?? 'export'),
            'failed' => true,
        ];
    }
}
