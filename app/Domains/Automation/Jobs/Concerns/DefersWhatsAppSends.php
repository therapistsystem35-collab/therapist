<?php

declare(strict_types=1);

namespace App\Domains\Automation\Jobs\Concerns;

use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Logging\LogRedactor;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\DTO\WhatsAppFailedSend;
use App\Domains\Automation\Exceptions\WhatsAppSendDeferred;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Support\WhatsAppBackoff;
use App\Domains\Automation\Support\WhatsAppRecipientHash;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * For a queued job that sends WhatsApp. A deferred send puts a delayed copy of the job back on its
 * queue instead of release(): release() counts as an attempt, so a few budget waits would use up
 * the job's $tries before its first real failure. The copy carries how often it was deferred and
 * how many of those were Meta throttles. After whatsapp.meta_throttle_max_deferrals throttles the
 * job gives up and takes its own final failure path.
 *
 * The properties have defaults so a job serialised before this trait existed still runs.
 */
trait DefersWhatsAppSends
{
    /** How many times this message was deferred, for any reason. */
    public int $deferrals = 0;

    /** How many of those deferrals were Meta throttles. */
    public int $throttleRetries = 0;

    /** Unix time of the first deferral, for the default deadline. */
    public ?int $deferredSince = null;

    private static bool $redispatchingWhatsAppSend = false;

    /**
     * A new instance of this job with the same arguments. The trait sets the deferral counters.
     */
    abstract protected function freshWhatsAppSendCopy(): static;

    public function wasDeferred(): bool
    {
        return $this->deferrals > 0;
    }

    /**
     * True when the message has waited longer than whatsapp.deferral_deadline_hours since its first
     * deferral. Jobs with their own deadline (a reminder, an OTP) check that instead.
     */
    protected function whatsAppDeferralExpired(): bool
    {
        return $this->deferredSince !== null
            && now()->getTimestamp() - $this->deferredSince > (int) config('whatsapp.deferral_deadline_hours') * 3600;
    }

    /**
     * Puts the delayed copy on the queue. False when Meta kept throttling past the cap: the failed
     * outbound row is written once and the caller takes its final failure path.
     */
    protected function deferWhatsAppSend(WhatsAppSendDeferred $deferred): bool
    {
        $throttleRetries = $this->throttleRetries + ($deferred->reason->isMetaThrottle() ? 1 : 0);

        if ($deferred->reason->isMetaThrottle() && $throttleRetries > (int) config('whatsapp.meta_throttle_max_deferrals')) {
            $this->recordThrottledGiveUp($deferred);

            return false;
        }

        // On the sync queue the copy would run at once and defer again, forever.
        if (self::$redispatchingWhatsAppSend) {
            throw new LogicException('A deferred WhatsApp send cannot wait on the sync queue.', 0, $deferred);
        }

        $delay = WhatsAppBackoff::delay($deferred, $throttleRetries, $this->deferrals);

        $copy = $this->freshWhatsAppSendCopy();
        $copy->deferrals = $this->deferrals + 1;
        $copy->throttleRetries = $throttleRetries;
        $copy->deferredSince = $this->deferredSince ?? now()->getTimestamp();
        // The copy's constructor picks its queue, so a job queued before the WhatsApp queues
        // existed moves onto them.
        if ($this->connection !== null) {
            $copy->onConnection($this->connection);
        }
        $copy->delay(now()->addSeconds($delay));

        self::$redispatchingWhatsAppSend = true;

        try {
            dispatch($copy);
        } finally {
            self::$redispatchingWhatsAppSend = false;
        }

        try {
            Log::info('whatsapp.send_deferred', [
                'job' => class_basename(static::class),
                'reason' => $deferred->reason->value,
                'retry_in_seconds' => $delay,
                'deferrals' => $copy->deferrals,
                'throttle_retries' => $throttleRetries,
            ]);
        } catch (\Throwable) {
            // Logging must never undo the re-dispatch.
        }

        return true;
    }

    /**
     * A deferred send this job is dropping at its own deadline (an expired code, a stale notice):
     * one failed outbound row, so the message does not vanish from the log.
     */
    protected function recordDroppedWhatsAppSend(MessageData $data): void
    {
        $this->recordFailedWhatsAppSend(WhatsAppFailedSend::fromMessage(
            $data,
            WhatsAppFailedSend::DEFERRAL_EXPIRED,
            app(WhatsAppRecipientHash::class)->of($data->to),
        ));
    }

    private function recordThrottledGiveUp(WhatsAppSendDeferred $deferred): void
    {
        if ($deferred->failedSend !== null) {
            $this->recordFailedWhatsAppSend($deferred->failedSend);
        }
    }

    private function recordFailedWhatsAppSend(WhatsAppFailedSend $failed): void
    {
        try {
            app(IOutboundMessageRepository::class)->recordFailedSend(
                $failed->templateKey,
                $failed->therapistId,
                $failed->userId,
                $failed->errorCode,
                $failed->provider,
                $failed->context,
                $failed->recipientHash,
            );
        } catch (\Throwable $e) {
            try {
                SystemErrorReporter::report('whatsapp.outbound_log_failed', 'warning', [
                    'exception_class' => $e::class,
                    'message' => LogRedactor::maskSensitiveSubstrings($e->getMessage()),
                ], $e);
            } catch (\Throwable) {
                // Logging must never throw.
            }
        }
    }
}
