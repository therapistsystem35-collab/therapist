<?php

declare(strict_types=1);

namespace App\Http\Resources\Shared\Notifications;

use App\Core\Support\EncryptedId;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Presenters\NotificationPresenter;
use App\Domains\Notifications\Support\ExportReadyDownloadGate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * GET /api/me/notifications/{notification}. `downloadUrl` is set only for an export the gate still allows;
 * the SPA downloads it instead of opening the detail.
 *
 * @mixin Notification
 */
final class NotificationDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Notification $record */
        $record = $this->resource;

        return [
            'notification' => [
                'id' => EncryptedId::encode((int) $record->id),
                'title' => (string) $record->title,
                'body' => NotificationPresenter::body($record),
                'subtitle' => $record->created_at?->format('M d, Y · g:i A') ?? '',
                'type' => (string) $record->type,
            ],
            'downloadUrl' => ExportReadyDownloadGate::actionUrl($record),
            'actionUrl' => NotificationPresenter::actionUrl($record),
            'actionExpired' => NotificationPresenter::actionExpired($record),
        ];
    }
}
