<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Core\Logging\LogRedactor;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Settings\Interface\Services\IAdminSettingService;
use App\Domains\Subscriptions\Models\SubscriptionExpiryWhatsAppDelivery;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Users\Models\User;
use Throwable;
use App\Core\ExceptionHandling\SystemErrorReporter;

final class SubscriptionExpiryWhatsAppSenderService
{
    public function __construct(
        private readonly IMessageChannel $messageChannel,
        private readonly IAuditLogService $auditLogService,
        private readonly IAdminSettingService $adminSettingService,
    ) {}

    public function sendIfStillDue(int $deliveryId): void
    {
        $claimed = SubscriptionExpiryWhatsAppDelivery::query()
            ->whereKey($deliveryId)
            ->where('status', SubscriptionExpiryWhatsAppDelivery::STATUS_QUEUED)
            ->update([
                'status' => SubscriptionExpiryWhatsAppDelivery::STATUS_PROCESSING,
                'updated_at' => now(),
            ]);

        if ($claimed !== 1) {
            return;
        }

        $delivery = SubscriptionExpiryWhatsAppDelivery::query()
            ->with('therapistProfile.user')
            ->find($deliveryId);

        $profile = $delivery?->therapistProfile;
        $user = $profile?->user;
        $endsAt = $profile?->subscription_ends_at;
        $capturedEndsAt = $delivery?->captured_subscription_ends_at;
        $now = now();

        // Re-read the live profile end date. A grace extension or renewal after
        // queueing must skip — never send from the stale captured timestamp alone.

        if ($delivery === null
            || $profile === null
            || $user === null
            || $endsAt === null
            || $capturedEndsAt === null
            || $user->blocked_at !== null
            || ! $endsAt->equalTo($capturedEndsAt)
            || ! $endsAt->gt($now)
            || ! $endsAt->lt($now->copy()->addHours(24))
            || ! $endsAt->isTomorrow()) {
            $this->markStatus($deliveryId, SubscriptionExpiryWhatsAppDelivery::STATUS_SKIPPED);

            return;
        }

        $phone = trim((string) ($user->phone ?? ''));

        if ($phone === '') {
            $this->markStatus($deliveryId, SubscriptionExpiryWhatsAppDelivery::STATUS_SKIPPED);

            return;
        }

        if (! $this->adminSettingService->areWhatsAppRemindersEnabled()) {
            $this->markStatus($deliveryId, SubscriptionExpiryWhatsAppDelivery::STATUS_SKIPPED);
            $this->auditSkipBestEffort($user, $capturedEndsAt, $deliveryId, $phone);

            return;
        }

        $therapistName = trim((string) $user->first_name.' '.(string) $user->last_name);

        if ($therapistName === '') {
            $therapistName = 'Therapist';
        }

        // Twilio Content template: past-tense expired notice. Variable count/order
        // stays {{1}} = therapist display name until a new approved template says otherwise.
        $this->messageChannel->send(new MessageData(
            to: $phone,
            body: '',
            variables: ['1' => $therapistName],
            contentSid: trim((string) config('services.twilio.whatsapp_subscription_expiry_template')),
        ));

        $this->markStatus($deliveryId, SubscriptionExpiryWhatsAppDelivery::STATUS_SENT, sent: true);

        try {
            $this->auditLogService->log(
                'therapist.subscription_expiry_whatsapp_sent',
                $user,
                null,
                [],
                [
                    'subscription_ends_at' => $capturedEndsAt->toIso8601String(),
                    'channel' => 'whatsapp',
                    'template' => 'theralink_subscription_expiry',
                    'phone_last4' => substr($phone, -4),
                ],
            );
        } catch (Throwable $auditFailure) {
            $this->logInfoBestEffort(
                'therapist.subscription_expiry_whatsapp_audit_failed',
                $deliveryId,
                $auditFailure,
            );
        }
    }

    private function markStatus(int $deliveryId, string $status, bool $sent = false): void
    {
        SubscriptionExpiryWhatsAppDelivery::query()
            ->whereKey($deliveryId)
            ->update([
                'status' => $status,
                'sent_at' => $sent ? now() : null,
                'failed_at' => $status === SubscriptionExpiryWhatsAppDelivery::STATUS_FAILED
                    ? now()
                    : null,
                'updated_at' => now(),
            ]);
    }

    private function auditSkipBestEffort(
        User $user,
        \Illuminate\Support\Carbon $capturedEndsAt,
        int $deliveryId,
        string $phone,
    ): void {
        try {
            $this->auditLogService->log(
                'therapist.subscription_expiry_whatsapp_skipped_reminders_disabled',
                $user,
                null,
                [],
                [
                    'delivery_id' => $deliveryId,
                    'subscription_ends_at' => $capturedEndsAt->toIso8601String(),
                    'channel' => 'whatsapp',
                    'template' => 'theralink_subscription_expiry',
                    'phone_last4' => substr($phone, -4),
                ],
            );
        } catch (Throwable $auditFailure) {
            $this->logInfoBestEffort(
                'therapist.subscription_expiry_whatsapp_skip_audit_failed',
                $deliveryId,
                $auditFailure,
            );
        }
    }

    private function logInfoBestEffort(string $event, int $deliveryId, Throwable $failure): void
    {
        try {
            SystemErrorReporter::report($event, 'info', [
                'delivery_id' => $deliveryId,
                'exception_class' => $failure::class,
                'error' => LogRedactor::maskSensitiveSubstrings($failure->getMessage()),
            ], $failure);
        } catch (Throwable) {
            // Logging must never escape the queued delivery boundary.
        }
    }
}
