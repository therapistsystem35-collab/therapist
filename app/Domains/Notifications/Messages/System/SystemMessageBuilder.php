<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Messages\System;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use InvalidArgumentException;

final class SystemMessageBuilder
{
    /**
     * @return array{title: string, message: string}
     */
    public function build(NotifiableEvent $event, string $recipientRole): array
    {
        $type = $event->getType();

        if (! $type instanceof SystemNotificationType) {
            throw new InvalidArgumentException('Event type is not a SystemNotificationType.');
        }

        $payload = $event->getPayload();
        $therapistName = (string) ($payload['therapist_name'] ?? 'Therapist');

        return match ($type) {
            SystemNotificationType::STORAGE_80 => $recipientRole === 'admin'
                ? throw new InvalidArgumentException('STORAGE_80 is therapist-only.')
                : [
                    'title'   => 'Storage at 80%',
                    'message' => 'You are using 80% of your storage quota. Consider removing unused files.',
                ],
            SystemNotificationType::STORAGE_95 => match ($recipientRole) {
                'admin' => [
                    'title'   => 'Therapist Storage at 95%',
                    'message' => "{$therapistName} is using 95% of their storage quota.",
                ],
                default => [
                    'title'   => 'Storage at 95%',
                    'message' => 'You are using 95% of your storage quota. Uploads will be blocked when full.',
                ],
            },
            SystemNotificationType::STORAGE_FULL => match ($recipientRole) {
                'admin' => [
                    'title'   => 'Therapist Storage Full',
                    'message' => "{$therapistName}'s storage is full. Uploads are now blocked.",
                ],
                default => [
                    'title'   => 'Storage Full',
                    'message' => 'Your storage is full. New uploads are now blocked.',
                ],
            },
            SystemNotificationType::SUB_EXPIRY_7D => match ($recipientRole) {
                'admin' => [
                    'title'   => 'Therapist Subscription Expiring',
                    'message' => "{$therapistName}'s subscription expires in 7 days.",
                ],
                default => [
                    'title'   => 'Subscription Expiring Soon',
                    'message' => 'Your subscription expires in 7 days.',
                ],
            },
            SystemNotificationType::SUB_EXPIRY_1D => match ($recipientRole) {
                'admin' => [
                    'title'   => 'Therapist Subscription Expiring Tomorrow',
                    'message' => "{$therapistName}'s subscription expires tomorrow.",
                ],
                default => [
                    'title'   => 'Subscription Expiring Tomorrow',
                    'message' => 'Your subscription expires tomorrow. Renew now to avoid losing access.',
                ],
            },
            SystemNotificationType::SUB_EXPIRED => match ($recipientRole) {
                'admin' => [
                    'title'   => 'Therapist Subscription Expired',
                    'message' => "{$therapistName}'s subscription has expired.",
                ],
                default => [
                    'title'   => 'Subscription Expired',
                    'message' => 'Your subscription has expired. Contact your administrator.',
                ],
            },
            SystemNotificationType::ACCOUNT_SUSPENDED => match ($recipientRole) {
                'admin' => [
                    'title'   => 'Therapist Account Suspended',
                    'message' => "{$therapistName}'s account has been suspended.",
                ],
                default => [
                    'title'   => 'Account Suspended',
                    'message' => 'Your account has been suspended. Contact your administrator.',
                ],
            },
            SystemNotificationType::ACCOUNT_REACTIVATED => match ($recipientRole) {
                'admin' => [
                    'title'   => 'Therapist Account Reactivated',
                    'message' => "{$therapistName}'s account has been reactivated.",
                ],
                default => [
                    'title'   => 'Account Reactivated',
                    'message' => 'Your account has been reactivated. You can now log in.',
                ],
            },
            SystemNotificationType::EXPORT_READY => [
                'title'   => 'Export ready',
                'message' => (string) ($payload['file_name'] ?? 'Your export is ready to download.'),
            ],
            SystemNotificationType::EXPORT_FAILED => [
                'title'   => 'Export failed',
                'message' => (string) ($payload['error_message'] ?? 'We could not prepare your export. Please try again.'),
            ],
        };
    }
}
