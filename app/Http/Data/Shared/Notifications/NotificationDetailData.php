<?php

declare(strict_types=1);

namespace App\Http\Data\Shared\Notifications;

use App\Core\Support\EncryptedId;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Presenters\NotificationPresenter;
use App\Domains\Notifications\Support\ExportReadyDownloadGate;
use Spatie\LaravelData\Data;

/** GET /api/me/notifications/{notification}. `downloadUrl` is set for an export that can still be downloaded. */
final class NotificationDetailData extends Data
{
    public function __construct(
        public NotificationSummaryData $notification,
        public ?string $downloadUrl,
        public ?string $actionUrl,
        public bool $actionExpired,
    ) {}

    public static function forNotification(Notification $record): self
    {
        return new self(
            notification: new NotificationSummaryData(
                id: EncryptedId::encode((int) $record->id),
                title: (string) $record->title,
                body: NotificationPresenter::body($record),
                subtitle: $record->created_at?->format('M d, Y · g:i A') ?? '',
                type: (string) $record->type,
            ),
            downloadUrl: ExportReadyDownloadGate::actionUrl($record),
            actionUrl: NotificationPresenter::actionUrl($record),
            actionExpired: NotificationPresenter::actionExpired($record),
        );
    }
}
