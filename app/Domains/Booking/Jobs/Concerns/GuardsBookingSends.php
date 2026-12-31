<?php

declare(strict_types=1);

namespace App\Domains\Booking\Jobs\Concerns;

use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\DTO\WhatsAppTemplateMessage;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Exceptions\WhatsAppSendDeferred;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Booking\DTO\BookingSendDecision;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingSendGuard;
use App\Domains\Booking\Services\BookingTherapistNotifier;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * For a booking WhatsApp job (never the verification code). Asks the send guard before the send. A hold puts a
 * delayed copy of the job back on its queue (not release(), which would use up the tries) and writes the log row;
 * a suppression writes the log row and stops; one that waited past its deadline also tells the therapist to call.
 * Needs DefersWhatsAppSends (freshWhatsAppSendCopy and its counters).
 */
trait GuardsBookingSends
{
    private static bool $holdingBookingSend = false;

    /**
     * An atomic claim on one message: false when another run holds it or already sent it. Keep it on success
     * with forgetBookingClaim() never called; call forgetBookingClaim() when the send did not happen.
     */
    protected function claimBookingSend(string $key, int $seconds = 300): bool
    {
        return Cache::add($key, 'sending', $seconds);
    }

    protected function keepBookingClaim(string $key, int $seconds): void
    {
        Cache::put($key, 'sent', $seconds);
    }

    protected function forgetBookingClaim(string $key): void
    {
        Cache::forget($key);
    }

    /**
     * Sends one claimed booking message. Asks bookingSendAllowed() first; a WhatsApp hold defers the job,
     * and a permanent refusal (a bad number, no WhatsApp, a policy or template refusal) blocks the number
     * and fails the job at once, since the next try would fail the same way. The claim is kept for
     * $keepClaimSeconds only when the message went out. True when sent; false when the caller stops.
     *
     * @param  Closure(): CarbonImmutable  $deadline  evaluated just before the send check
     * @param  Closure(): WhatsAppTemplateMessage  $template  built only once the send is allowed
     */
    protected function sendClaimedBookingMessage(
        IMessageChannel $channel,
        BookingSendGuard $guard,
        BookingRequest $request,
        string $templateKey,
        string $phone,
        string $claim,
        int $keepClaimSeconds,
        Closure $deadline,
        Closure $template,
    ): bool {
        $sent = false;

        try {
            if (! $this->bookingSendAllowed($request, $templateKey, $phone, $deadline())) {
                return false;
            }

            $channel->send(new MessageData(
                to: $phone,
                body: '',
                template: $template(),
                context: new MessageContext(MessageContext::BOOKING_REQUEST, (int) $request->id),
            ));
            $sent = true;
        } catch (WhatsAppSendDeferred $deferred) {
            if ($this->deferWhatsAppSend($deferred)) {
                return false;
            }

            $this->fail($deferred->getPrevious() ?? $deferred);

            return false;
        } catch (MessageDeliveryException $e) {
            if ($e->isPermanent()) {
                $guard->blockPhone($request, $e->metaError()?->graphCode !== null ? (string) $e->metaError()->graphCode : null);
                $this->fail($e);

                return false;
            }

            throw $e;
        } finally {
            if ($sent) {
                $this->keepBookingClaim($claim, $keepClaimSeconds);
                $guard->recordSent($request, $phone);
            } else {
                $this->forgetBookingClaim($claim);
            }
        }

        return true;
    }

    /**
     * True when the message may be sent now. False when it was held or suppressed here (the caller returns).
     */
    protected function bookingSendAllowed(BookingRequest $request, string $templateKey, string $phone, CarbonImmutable $deadline): bool
    {
        $guard = app(BookingSendGuard::class);
        $decision = $guard->decide($request, $phone, $deadline);

        if ($decision->isSend()) {
            return true;
        }

        if ($decision->reason !== BookingSendDecision::HELD_RATE) {
            $guard->logNotSent($request, $templateKey, (string) $decision->reason, $phone);
        }

        if ($decision->isHold()) {
            $this->holdBookingSend($decision->retryAfterSeconds);

            return false;
        }

        if ($decision->reason === BookingSendDecision::SUPPRESSED_HOLD_EXPIRED) {
            try {
                app(BookingTherapistNotifier::class)->patientMessageNotSent((int) $request->id);
            } catch (\Throwable $e) {
                Log::warning('Booking message not sent: the therapist notice failed.', ['booking_request_id' => $request->id, 'exception_class' => $e::class]);
            }
        }

        return false;
    }

    private function holdBookingSend(int $seconds): void
    {
        // On the sync queue the copy would run at once and hold again, forever.
        if (self::$holdingBookingSend) {
            throw new LogicException('A held booking WhatsApp cannot wait on the sync queue.');
        }

        $copy = $this->freshWhatsAppSendCopy();
        $copy->deferrals = $this->deferrals;
        $copy->throttleRetries = $this->throttleRetries;
        $copy->deferredSince = $this->deferredSince;

        if ($this->connection !== null) {
            $copy->onConnection($this->connection);
        }

        $copy->delay(now()->addSeconds($seconds));
        self::$holdingBookingSend = true;

        try {
            dispatch($copy);
        } finally {
            self::$holdingBookingSend = false;
        }
    }
}
