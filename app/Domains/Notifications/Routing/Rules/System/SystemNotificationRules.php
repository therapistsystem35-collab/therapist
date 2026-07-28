<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Routing\Rules\System;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Enums\System\SystemNotificationType;

final class SystemNotificationRules
{
    /**
     * @return list<string>
     */
    public function resolve(NotifiableEvent $event): array
    {
        $type = $event->getType();

        if (! $type instanceof SystemNotificationType) {
            return [];
        }

        return match ($type) {
            SystemNotificationType::STORAGE_80 => ['therapist'],
            SystemNotificationType::STORAGE_95 => ['therapist', 'admin'],
            SystemNotificationType::STORAGE_FULL => ['therapist', 'admin'],
            SystemNotificationType::PATIENT_LIMIT_REACHED => ['therapist'],
            SystemNotificationType::SUB_EXPIRY_7D => ['therapist', 'admin'],
            SystemNotificationType::SUB_EXPIRY_1D => ['therapist', 'admin'],
            SystemNotificationType::SUB_EXPIRED => ['therapist', 'admin'],
            SystemNotificationType::ACCOUNT_SUSPENDED => ['therapist', 'admin'],
            SystemNotificationType::ACCOUNT_REACTIVATED => ['therapist', 'admin'],
            SystemNotificationType::THERAPIST_CREATION_POST_COMMIT_FAILED => ['admin'],
            SystemNotificationType::THERAPIST_ACTIVATION_MESSAGE_FAILED => ['admin'],
            SystemNotificationType::EXPORT_READY => ['requesting_user'],
            SystemNotificationType::EXPORT_FAILED => ['requesting_user'],
            SystemNotificationType::BACKUP_FAILED => ['admin'],
            // Admin-authored broadcasts bypass the router (CreateNotificationData
            // per recipient). Empty roles keep notify() from creating accidental rows.
            SystemNotificationType::AdminBroadcast => [],
        };
    }
}
