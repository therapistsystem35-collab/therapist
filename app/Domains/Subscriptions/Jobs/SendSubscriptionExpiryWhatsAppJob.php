<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Jobs;

use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Logging\LogRedactor;
use App\Domains\Automation\Enums\WhatsAppSendClass;
use App\Domains\Automation\Exceptions\WhatsAppSendDeferred;
use App\Domains\Automation\Jobs\Concerns\DefersWhatsAppSends;
use App\Domains\Subscriptions\Models\SubscriptionExpiryWhatsAppDelivery;
use App\Domains\Subscriptions\Services\SubscriptionExpiryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Runs on the whatsapp queue. A send the shared budget holds is deferred: the delivery goes back
 * to queued and a delayed copy re-checks it is still due before sending.
 */
final class SendSubscriptionExpiryWhatsAppJob implements ShouldQueue
{
    use DefersWhatsAppSends;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public readonly int $deliveryId)
    {
        $this->onQueue(WhatsAppSendClass::Standard->queue());
    }

    public function handle(SubscriptionExpiryService $expiryService): void
    {
        try {
            $expiryService->sendWhatsAppIfStillDue($this->deliveryId);
        } catch (WhatsAppSendDeferred $deferred) {
            if ($this->deferWhatsAppSend($deferred)) {
                return;
            }

            $failure = $deferred->getPrevious() ?? $deferred;
            $this->markFailedBestEffort();
            $this->logFailureBestEffort('therapist.subscription_expiry_whatsapp_failed', $failure);

            throw $failure;
        } catch (Throwable $failure) {
            $this->markFailedBestEffort();
            $this->logFailureBestEffort(
                'therapist.subscription_expiry_whatsapp_failed',
                $failure,
            );

            throw $failure;
        }
    }

    protected function freshWhatsAppSendCopy(): static
    {
        return new self($this->deliveryId);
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
            SystemErrorReporter::report($event, 'error', [
                'delivery_id' => $this->deliveryId,
                'exception_class' => $failure::class,
                'error' => LogRedactor::maskSensitiveSubstrings($failure->getMessage()),
            ], $failure);
        } catch (Throwable) {
            // Logging must never escape the queued delivery boundary.
        }
    }
}
