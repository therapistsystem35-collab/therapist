<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Messages\System;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use InvalidArgumentException;

final class SystemMessageBuilder
{
    /**
     * @return list<string>
     */
    public function roles(NotifiableEvent $event): array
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
            SystemNotificationType::WHATSAPP_RECIPIENTS_80,
            SystemNotificationType::WHATSAPP_RECIPIENTS_95,
            SystemNotificationType::WHATSAPP_QUALITY_DROPPED,
            SystemNotificationType::WHATSAPP_LIMIT_CHANGED,
            SystemNotificationType::WHATSAPP_ACCOUNT_UPDATE => ['admin'],
            SystemNotificationType::EXERCISE_LIBRARY_IMPORT_FINISHED => ['requesting_user'],
            SystemNotificationType::EXERCISE_LIBRARY_IMAGES_BACKFILL_FINISHED => ['requesting_user'],
            // Admin-authored broadcasts bypass the router (CreateNotificationData
            // per recipient). Empty roles keep notify() from creating accidental rows.
            SystemNotificationType::AdminBroadcast => [],
            SystemNotificationType::SUB_RENEWAL_GRACE => ['therapist', 'admin'],
            SystemNotificationType::ADDON_EXPIRY_1D => ['therapist'],
            SystemNotificationType::REFERRAL_GIFT_GRANTED => ['therapist'],
        };
    }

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
        $failedStep = (string) ($payload['failed_step'] ?? 'post-creation setup');
        $maxPatients = (int) ($payload['max_patients'] ?? 0);
        $expiresAt = (string) ($payload['expires_at'] ?? '');
        $failureReason = (string) ($payload['reason'] ?? 'an unexpected error occurred');
        $exportLabel = (string) ($payload['export_label'] ?? '');

        return match ($type) {
            SystemNotificationType::STORAGE_80 => $recipientRole === 'admin'
                ? throw new InvalidArgumentException('STORAGE_80 is therapist-only.')
                : [
                    'title' => 'Storage at 80%',
                    'message' => 'You are using 80% of your storage quota. Consider removing unused files.',
                ],
            SystemNotificationType::STORAGE_95 => match ($recipientRole) {
                'admin' => [
                    'title' => 'Therapist Storage at 95%',
                    'message' => "{$therapistName} is using 95% of their storage quota.",
                ],
                default => [
                    'title' => 'Storage at 95%',
                    'message' => 'You are using 95% of your storage quota. Uploads will be blocked when full.',
                ],
            },
            SystemNotificationType::STORAGE_FULL => match ($recipientRole) {
                'admin' => [
                    'title' => 'Therapist Storage Full',
                    'message' => "{$therapistName}'s storage is full. Uploads are now blocked.",
                ],
                default => [
                    'title' => 'Storage Full',
                    'message' => 'Your storage is full. New uploads are now blocked.',
                ],
            },
            SystemNotificationType::PATIENT_LIMIT_REACHED => $recipientRole === 'admin'
                ? throw new InvalidArgumentException('PATIENT_LIMIT_REACHED is therapist-only.')
                : [
                    'title' => 'Patient Limit Reached',
                    'message' => "You have reached your patient limit of {$maxPatients}. Upgrade your plan or contact support before adding more patients.",
                ],
            SystemNotificationType::SUB_EXPIRY_7D => match ($recipientRole) {
                'admin' => [
                    'title' => 'Therapist Subscription Expiring',
                    'message' => "{$therapistName}'s subscription expires in 7 days.",
                ],
                default => [
                    'title' => 'Subscription Expiring Soon',
                    'message' => 'Your subscription expires in 7 days.',
                ],
            },
            SystemNotificationType::SUB_EXPIRY_1D => match ($recipientRole) {
                'admin' => [
                    'title' => 'Therapist Subscription Expiring Tomorrow',
                    'message' => "{$therapistName}'s subscription expires tomorrow.",
                ],
                default => [
                    'title' => 'Subscription Expiring Tomorrow',
                    'message' => 'Your subscription expires tomorrow. Renew now to avoid losing access.',
                ],
            },
            SystemNotificationType::SUB_EXPIRED => match ($recipientRole) {
                'admin' => [
                    'title' => 'Therapist Subscription Expired',
                    'message' => "{$therapistName}'s subscription has expired.",
                ],
                default => [
                    'title' => 'Subscription Expired',
                    'message' => 'Your subscription has expired. Contact your administrator.',
                ],
            },
            SystemNotificationType::ACCOUNT_SUSPENDED => match ($recipientRole) {
                'admin' => [
                    'title' => 'Therapist Account Suspended',
                    'message' => "{$therapistName}'s account has been suspended.",
                ],
                default => [
                    'title' => 'Account Suspended',
                    'message' => 'Your account has been suspended. Contact your administrator.',
                ],
            },
            SystemNotificationType::ACCOUNT_REACTIVATED => match ($recipientRole) {
                'admin' => [
                    'title' => 'Therapist Account Reactivated',
                    'message' => "{$therapistName}'s account has been reactivated.",
                ],
                default => [
                    'title' => 'Account Reactivated',
                    'message' => 'Your account has been reactivated. You can now log in.',
                ],
            },
            SystemNotificationType::THERAPIST_CREATION_POST_COMMIT_FAILED => match ($recipientRole) {
                'admin' => [
                    'title' => 'Therapist Created with Follow-up Failure',
                    'message' => "The account for {$therapistName} was created, but {$failedStep} failed. Review the application logs and complete the follow-up step manually if needed.",
                ],
                default => throw new InvalidArgumentException('THERAPIST_CREATION_POST_COMMIT_FAILED is admin-only.'),
            },
            SystemNotificationType::THERAPIST_ACTIVATION_MESSAGE_FAILED => match ($recipientRole) {
                'admin' => [
                    'title' => 'Therapist Activation WhatsApp Failed',
                    'message' => "The account for {$therapistName} was created, but the activation WhatsApp could not be sent. Resend the activation link from Therapist Details after checking the Meta WhatsApp configuration.",
                ],
                default => throw new InvalidArgumentException('THERAPIST_ACTIVATION_MESSAGE_FAILED is admin-only.'),
            },
            SystemNotificationType::EXPORT_READY => match ($recipientRole) {
                'requesting_user' => $exportLabel !== ''
                    ? [
                        'title' => 'Export Ready',
                        'message' => $expiresAt !== ''
                            ? "Your {$exportLabel} is ready. Download it before {$expiresAt}."
                            : "Your {$exportLabel} is ready.",
                    ]
                    : [
                        'title' => 'Export Ready',
                        'message' => $expiresAt !== ''
                            ? "Export ready for {$therapistName}. Download it before {$expiresAt}."
                            : "Export ready for {$therapistName}.",
                    ],
                default => throw new InvalidArgumentException('EXPORT_READY is requesting-user-only.'),
            },
            SystemNotificationType::EXPORT_FAILED => match ($recipientRole) {
                'requesting_user' => $exportLabel !== ''
                    ? [
                        'title' => 'Export Failed',
                        'message' => "Your {$exportLabel} failed: {$failureReason}",
                    ]
                    : [
                        'title' => 'Export Failed',
                        'message' => "Export failed for {$therapistName}: {$failureReason}",
                    ],
                default => throw new InvalidArgumentException('EXPORT_FAILED is requesting-user-only.'),
            },
            SystemNotificationType::BACKUP_FAILED => match ($recipientRole) {
                'admin' => [
                    'title' => 'Database Backup Failed',
                    'message' => "The scheduled database backup failed: {$failureReason}",
                ],
                default => throw new InvalidArgumentException('BACKUP_FAILED is admin-only.'),
            },
            SystemNotificationType::WHATSAPP_RECIPIENTS_80,
            SystemNotificationType::WHATSAPP_RECIPIENTS_95,
            SystemNotificationType::WHATSAPP_QUALITY_DROPPED,
            SystemNotificationType::WHATSAPP_LIMIT_CHANGED,
            SystemNotificationType::WHATSAPP_ACCOUNT_UPDATE => $recipientRole === 'admin'
                ? $this->whatsAppAlert($type, $payload)
                : throw new InvalidArgumentException($type->name.' is admin-only.'),
            SystemNotificationType::EXERCISE_LIBRARY_IMPORT_FINISHED => match ($recipientRole) {
                'requesting_user' => [
                    'title' => 'Exercise library import finished',
                    'message' => $this->exerciseLibraryImportFinishedMessage($payload),
                ],
                default => throw new InvalidArgumentException('EXERCISE_LIBRARY_IMPORT_FINISHED is requesting-user-only.'),
            },
            SystemNotificationType::EXERCISE_LIBRARY_IMAGES_BACKFILL_FINISHED => match ($recipientRole) {
                'requesting_user' => [
                    'title' => 'Missing exercise covers attached',
                    'message' => $this->exerciseLibraryImagesBackfillFinishedMessage($payload),
                ],
                default => throw new InvalidArgumentException('EXERCISE_LIBRARY_IMAGES_BACKFILL_FINISHED is requesting-user-only.'),
            },
            SystemNotificationType::SUB_RENEWAL_GRACE => match ($recipientRole) {
                'admin' => [
                    'title' => 'Therapist Subscription Renewal Reminder',
                    'message' => "{$therapistName}'s subscription is in the renewal grace period.",
                ],
                default => [
                    'title' => 'Subscription Renewal Reminder',
                    'message' => 'Your subscription is in the renewal grace period. Renew to keep access.',
                ],
            },
            SystemNotificationType::ADDON_EXPIRY_1D => [
                'title' => 'Add-on Expiring Tomorrow',
                'message' => 'One of your add-ons expires tomorrow.',
            ],
            SystemNotificationType::REFERRAL_GIFT_GRANTED => [
                'title' => 'Referral Gift Granted',
                'message' => 'A referral gift has been added to your account.',
            ],
            SystemNotificationType::AdminBroadcast => throw new InvalidArgumentException(
                'AdminBroadcast uses admin-authored title/message via CreateNotificationData, not SystemMessageBuilder.',
            ),
        };
    }

    /**
     * Counts, ratings and Meta event names only: never a phone number or a recipient hash.
     *
     * @param  array<string, mixed>  $payload
     * @return array{title: string, message: string}
     */
    private function whatsAppAlert(SystemNotificationType $type, array $payload): array
    {
        $count = (int) ($payload['count'] ?? 0);
        $limit = (int) ($payload['limit'] ?? 0);
        $from = (string) ($payload['from'] ?? 'unknown');
        $to = (string) ($payload['to'] ?? 'unknown');
        $event = (string) ($payload['event'] ?? 'an account event');

        return match ($type) {
            SystemNotificationType::WHATSAPP_RECIPIENTS_80 => [
                'title' => 'WhatsApp Recipients at 80%',
                'message' => "WhatsApp messaged {$count} of {$limit} allowed unique numbers in the last 24 hours. Nothing is paused yet.",
            ],
            SystemNotificationType::WHATSAPP_RECIPIENTS_95 => [
                'title' => 'WhatsApp Recipients at 95%',
                'message' => "WhatsApp messaged {$count} of {$limit} allowed unique numbers in the last 24 hours. Messages to new numbers wait until the count drops; login codes and lockout notices still go out.",
            ],
            SystemNotificationType::WHATSAPP_QUALITY_DROPPED => [
                'title' => 'WhatsApp Quality Dropped',
                'message' => "Meta rates the WhatsApp sender's quality {$to} (was {$from}). Check recent templates and opt-outs in WhatsApp Manager.",
            ],
            SystemNotificationType::WHATSAPP_LIMIT_CHANGED => [
                'title' => 'WhatsApp Messaging Limit Changed',
                'message' => "Meta changed the WhatsApp daily messaging limit from {$from} to {$to} unique numbers.",
            ],
            SystemNotificationType::WHATSAPP_ACCOUNT_UPDATE => [
                'title' => 'WhatsApp Account Update',
                'message' => "Meta sent a WhatsApp account update: {$event}. Check WhatsApp Manager.",
            ],
            default => throw new InvalidArgumentException($type->name.' is not a WhatsApp alert.'),
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function exerciseLibraryImportFinishedMessage(array $payload): string
    {
        $queued = (int) ($payload['queued_source_count'] ?? 0);
        $failedJobs = (int) ($payload['failed_jobs'] ?? 0);

        if ($failedJobs > 0) {
            return "Import finished for {$queued} Excel row(s), with {$failedJobs} failed job chunk(s). Open Exercises to review the library.";
        }

        return "Import finished for {$queued} Excel row(s). Open Exercises to view the updated library.";
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function exerciseLibraryImagesBackfillFinishedMessage(array $payload): string
    {
        $queued = (int) ($payload['queued_exercise_count'] ?? 0);
        $failedJobs = (int) ($payload['failed_jobs'] ?? 0);

        if ($failedJobs > 0) {
            return "Finished attaching missing covers for {$queued} exercise(s), with {$failedJobs} failed job chunk(s). Open Exercises to review.";
        }

        return "Finished attaching missing covers for {$queued} exercise(s). Open Exercises to view the updated library.";
    }
}
