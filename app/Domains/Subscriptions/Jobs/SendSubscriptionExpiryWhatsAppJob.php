<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Jobs;

use App\Core\Logging\LogRedactor;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Subscriptions\Models\SubscriptionExpiryWhatsAppDelivery;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class SendSubscriptionExpiryWhatsAppJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public readonly int $deliveryId) {}

    public function handle(
        IMessageChannel $messageChannel,
        IAuditLogService $auditLogService,
    ): void {
        try {
            $this->sendIfStillDue($messageChannel, $auditLogService);
        } catch (Throwable $failure) {
            $this->markFailedBestEffort();
            $this->logFailureBestEffort(
                'therapist.subscription_expiry_whatsapp_failed',
                $failure,
            );
        }
    }

    private function sendIfStillDue(
        IMessageChannel $messageChannel,
        IAuditLogService $auditLogService,
    ): void {
        $claimed = SubscriptionExpiryWhatsAppDelivery::query()
            ->whereKey($this->deliveryId)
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
            ->find($this->deliveryId);

        $profile = $delivery?->therapistProfile;
        $user = $profile?->user;
        $endsAt = $profile?->subscription_ends_at;
        $capturedEndsAt = $delivery?->captured_subscription_ends_at;
        $now = now();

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
            $this->markStatus(SubscriptionExpiryWhatsAppDelivery::STATUS_SKIPPED);

            return;
        }

        $phone = trim((string) ($user->phone ?? ''));

        if ($phone === '') {
            $this->markStatus(SubscriptionExpiryWhatsAppDelivery::STATUS_SKIPPED);

            return;
        }

        $therapistName = trim((string) $user->first_name.' '.(string) $user->last_name);

        if ($therapistName === '') {
            $therapistName = 'Therapist';
        }

        $messageChannel->send(new MessageData(
            to: $phone,
            body: '',
            variables: ['1' => $therapistName],
            contentSid: trim((string) config('services.twilio.whatsapp_subscription_expiry_template')),
        ));

        $this->markStatus(SubscriptionExpiryWhatsAppDelivery::STATUS_SENT, sent: true);

        try {
            $auditLogService->log(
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
            $this->logFailureBestEffort(
                'therapist.subscription_expiry_whatsapp_audit_failed',
                $auditFailure,
            );
        }
    }

    private function markStatus(string $status, bool $sent = false): void
    {
        SubscriptionExpiryWhatsAppDelivery::query()
            ->whereKey($this->deliveryId)
            ->update([
                'status' => $status,
                'sent_at' => $sent ? now() : null,
                'failed_at' => $status === SubscriptionExpiryWhatsAppDelivery::STATUS_FAILED
                    ? now()
                    : null,
                'updated_at' => now(),
            ]);
    }

    private function markFailedBestEffort(): void
    {
        try {
            $this->markStatus(SubscriptionExpiryWhatsAppDelivery::STATUS_FAILED);
        } catch (Throwable) {
            // State tracking must never escape the delivery failure boundary.
        }
    }

    private function logFailureBestEffort(string $event, Throwable $failure): void
    {
        try {
            Log::channel('logbull')->error($event, [
                'delivery_id' => $this->deliveryId,
                'exception_class' => $failure::class,
                'error' => LogRedactor::maskSensitiveSubstrings($failure->getMessage()),
            ]);
        } catch (Throwable) {
            // Logging must never escape the queued delivery boundary.
        }
    }
}
