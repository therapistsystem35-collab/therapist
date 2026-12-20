<?php

declare(strict_types=1);

namespace App\Domains\Booking\Jobs\Concerns;

use App\Domains\Booking\DTO\BookingSendDecision;
use App\Domains\Booking\Interface\Services\IBookingSendGuard;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingTherapistNotifier;
use Carbon\CarbonImmutable;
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
     * True when the message may be sent now. False when it was held or suppressed here (the caller returns).
     */
    protected function bookingSendAllowed(BookingRequest $request, string $templateKey, string $phone, CarbonImmutable $deadline): bool
    {
        $guard = app(IBookingSendGuard::class);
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
