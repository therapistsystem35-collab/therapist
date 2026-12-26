<?php

declare(strict_types=1);

namespace App\Domains\Booking\Jobs;

use App\Core\Logging\LogRedactor;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\DTO\WhatsAppTemplateMessage;
use App\Domains\Automation\Enums\WhatsAppSendClass;
use App\Domains\Automation\Exceptions\WhatsAppSendDeferred;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Jobs\Concerns\DefersWhatsAppSends;
use App\Domains\Automation\Support\WhatsAppParameterRedactor;
use App\Domains\Booking\Exceptions\BookingOtpDeliveryException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends one booking OTP over WhatsApp (spec 12.1, 12.1.5). Urgent: runs on whatsapp-otp and may
 * use the budget reserve. A deferred send waits on that queue without burning a try.
 *
 * Encrypted: the payload carries the plain code and the phone, so neither may sit readable in the
 * jobs or failed_jobs tables. Every log line and the final failure exception have the code removed.
 */
final class SendBookingOtpJob implements ShouldBeEncrypted, ShouldQueue
{
    use DefersWhatsAppSends;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public readonly string $e164,
        public readonly string $code,
        /** Unused since Twilio was removed. Kept so payloads already queued with it still unserialize. */
        public readonly ?string $contentSid = null,
        /**
         * Not used for the send: Meta verification_code is English only. Kept with its 'en' default
         * so payloads already queued with it still unserialize.
         */
        public readonly string $locale = 'en',
    ) {
        $this->onQueue(WhatsAppSendClass::Urgent->queue());
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30];
    }

    public function handle(IMessageChannel $channel): void
    {
        $attempt = $this->attempts();

        try {
            $channel->send($this->message());
        } catch (WhatsAppSendDeferred $deferred) {
            if ($this->deferWhatsAppSend($deferred)) {
                return;
            }

            $failure = $deferred->getPrevious() ?? $deferred;
            $safe = $this->scrub($failure->getMessage());
            $this->writeLog('error', 'Booking OTP delivery failed permanently.', $failure, $safe, ['attempt' => $attempt]);
            $this->fail(new BookingOtpDeliveryException('Booking OTP delivery failed: '.$safe));
        } catch (Throwable $failure) {
            $safe = $this->scrub($failure->getMessage());

            if ($attempt < $this->tries) {
                $delay = $this->backoff()[$attempt - 1] ?? 30;
                $this->writeLog('warning', 'Booking OTP delivery retry scheduled.', $failure, $safe, ['attempt' => $attempt, 'retry_in_seconds' => $delay]);
                $this->release($delay);

                return;
            }

            $this->writeLog('error', 'Booking OTP delivery failed permanently.', $failure, $safe, ['attempt' => $attempt]);
            $this->fail(new BookingOtpDeliveryException('Booking OTP delivery failed: '.$safe));
        }
    }

    protected function freshWhatsAppSendCopy(): static
    {
        return new self($this->e164, $this->code, $this->contentSid, $this->locale);
    }

    private function message(): MessageData
    {
        return new MessageData(
            to: $this->e164,
            body: '',
            // Meta verification_code is English only, whatever the page language.
            template: WhatsAppTemplateMessage::verificationCode($this->code),
        );
    }

    private function scrub(string $message): string
    {
        return WhatsAppParameterRedactor::redact($message, [$this->code]);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function writeLog(string $level, string $message, Throwable $failure, string $safeError, array $context): void
    {
        try {
            Log::log($level, $message, array_merge($context, [
                'recipient' => LogRedactor::maskContact($this->e164),
                'exception_class' => $failure::class,
                'error' => $safeError,
            ]));
        } catch (Throwable) {
            // Logging must never escape the queue retry boundary.
        }
    }
}
