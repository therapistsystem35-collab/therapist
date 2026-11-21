<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Presenters;

use App\Domains\Notifications\Enums\Clinical\ClinicalNotificationType;
use App\Domains\Notifications\Enums\Discipline\PhysioNotificationType;
use App\Domains\Notifications\Enums\NotificationType;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

final class NotificationPresenter
{
    public static function isUnread(Notification $notification): bool
    {
        if ($notification->read_at !== null) {
            return false;
        }

        return $notification->status === 'unread' || $notification->status === null;
    }

    public static function body(Notification $notification): string
    {
        return trim((string) ($notification->body ?? $notification->message ?? ''));
    }

    public static function actionUrl(Notification $notification): ?string
    {
        $actionUrl = $notification->metadata['action_url'] ?? null;

        return is_string($actionUrl) && trim($actionUrl) !== '' ? $actionUrl : null;
    }

    public static function actionExpired(Notification $notification): bool
    {
        $expiresAt = $notification->metadata['action_expires_at'] ?? null;

        return self::actionUrl($notification) !== null
            && is_string($expiresAt)
            && $expiresAt !== ''
            && Carbon::parse($expiresAt)->isPast();
    }

    public static function typeLabel(Notification $notification): string
    {
        $resolved = self::resolveNotificationType($notification);

        if ($resolved instanceof NotificationType) {
            return $resolved->label();
        }

        return Str::headline(str_replace('_', ' ', (string) $notification->type));
    }

    public static function senderName(Notification $notification): string
    {
        if (self::shouldDisplaySystemSenderName($notification)) {
            return 'TheraLink';
        }

        return ($notification->fromUser?->fullName() ?? '') ?: self::typeLabel($notification);
    }

    public static function category(Notification $notification): string
    {
        if ($notification->type === 'security') {
            return 'System';
        }

        if (SystemNotificationType::tryFrom((string) $notification->type) !== null) {
            return 'System';
        }

        return 'Activity';
    }

    public static function recipientUserId(Notification $notification): int
    {
        return (int) ($notification->user_id ?? $notification->to_user_id);
    }

    public static function resolveNotificationType(Notification $notification): ?NotificationType
    {
        return SystemNotificationType::tryFrom((string) $notification->type)
            ?? ClinicalNotificationType::tryFrom((string) $notification->type)
            ?? PhysioNotificationType::tryFrom((string) $notification->type);
    }

    public static function shouldDisplaySystemSenderName(Notification $notification): bool
    {
        $type = (string) $notification->type;

        if ($type === 'security') {
            return true;
        }

        if (ClinicalNotificationType::tryFrom($type) !== null) {
            return true;
        }

        $systemType = SystemNotificationType::tryFrom($type);

        if ($systemType === null) {
            return false;
        }

        return in_array($systemType, [
            SystemNotificationType::STORAGE_80,
            SystemNotificationType::STORAGE_95,
            SystemNotificationType::STORAGE_FULL,
            SystemNotificationType::PATIENT_LIMIT_REACHED,
            SystemNotificationType::SUB_EXPIRY_7D,
            SystemNotificationType::SUB_EXPIRY_1D,
            SystemNotificationType::SUB_EXPIRED,
            SystemNotificationType::THERAPIST_CREATION_POST_COMMIT_FAILED,
            SystemNotificationType::THERAPIST_ACTIVATION_MESSAGE_FAILED,
            SystemNotificationType::ADDON_EXPIRY_1D,
            SystemNotificationType::EXPORT_READY,
            SystemNotificationType::EXPORT_FAILED,
            SystemNotificationType::BACKUP_FAILED,
            SystemNotificationType::WHATSAPP_RECIPIENTS_80,
            SystemNotificationType::WHATSAPP_RECIPIENTS_95,
            SystemNotificationType::WHATSAPP_QUALITY_DROPPED,
            SystemNotificationType::WHATSAPP_LIMIT_CHANGED,
            SystemNotificationType::WHATSAPP_ACCOUNT_UPDATE,
            SystemNotificationType::EXERCISE_LIBRARY_IMPORT_FINISHED,
            SystemNotificationType::EXERCISE_LIBRARY_IMAGES_BACKFILL_FINISHED,
        ], true);
    }
}
