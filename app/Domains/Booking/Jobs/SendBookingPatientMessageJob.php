<?php

declare(strict_types=1);

namespace App\Domains\Booking\Jobs;

use App\Core\Logging\LogRedactor;
use App\Domains\Booking\Services\BookingPatientMessageService;
use App\Domains\Booking\Services\BookingTherapistNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One WhatsApp message to a patient about a booking (spec 12.1.6, edge 29). Retries like the
 * reminder job, then lands in failed_jobs and the therapist gets an in-app note to call the patient.
 * The appointment is never affected by a failed message.
 *
 * Carries only ids: the phone and the manage link are read when the job runs.
 */
final class SendBookingPatientMessageJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(
        public readonly string $type,
        public readonly int $bookingRequestId,
        /** For a rejection: the text to tell the patient. Null uses the stored reject reason. */
        public readonly ?string $reason = null,
    ) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30];
    }

    public function handle(BookingPatientMessageService $messages): void
    {
        $messages->deliver($this->type, $this->bookingRequestId, $this->reason);
    }

    public function failed(Throwable $failure): void
    {
        try {
            Log::error('Booking patient message failed permanently.', [
                'type' => $this->type,
                'booking_request_id' => $this->bookingRequestId,
                'exception_class' => $failure::class,
                'error' => LogRedactor::maskSensitiveSubstrings($failure->getMessage()),
            ]);

            app(BookingTherapistNotifier::class)->patientMessageFailed($this->bookingRequestId);
        } catch (Throwable) {
            // Reporting a failure must never raise a second one.
        }
    }
}
