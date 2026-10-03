<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Support;

use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use Illuminate\Support\Carbon;

/**
 * Whether an inbox notification can trigger an immediate export download.
 */
final class ExportReadyDownloadGate
{
    public static function allows(Notification $notification): bool
    {
        if ((string) $notification->type !== SystemNotificationType::EXPORT_READY->value) {
            return false;
        }

        $actionUrl = $notification->metadata['action_url'] ?? null;

        if (! is_string($actionUrl) || trim($actionUrl) === '') {
            return false;
        }

        $expiresAt = $notification->metadata['action_expires_at'] ?? null;

        return $expiresAt === null
            || (is_string($expiresAt) && Carbon::parse($expiresAt)->isFuture());
    }

    public static function actionUrl(Notification $notification): ?string
    {
        if (! self::allows($notification)) {
            return null;
        }

        $actionUrl = $notification->metadata['action_url'] ?? null;

        return is_string($actionUrl) ? $actionUrl : null;
    }
}
