<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Booking\DTO\CreateBookingRequestResult;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use Carbon\CarbonImmutable;

/**
 * The two limits per phone (spec 7.3): one request waiting, and at most `max_upcoming_per_phone`
 * upcoming online bookings. The submit checks them under the therapist lock; the flow also checks them
 * as soon as the phone is proven (a file match or a verified code), so a patient at the limit hears it
 * before picking everything else. A new patient's phone with codes off is proven by nothing, so it is
 * checked at submit only, with answers that give nothing away (spec 15.4 item 1).
 */
final class BookingPhoneLimits
{
    public function __construct(
        private readonly IBookingRequestRepository $requests,
        private readonly AppointmentClock $clock,
    ) {}

    /**
     * CreateBookingRequestResult::PENDING_LIMIT, ::UPCOMING_LIMIT, or null when the phone may book.
     * A direct confirm (a matched returning patient) adds no pending row, so the pending limit skips it.
     */
    public function reached(int $therapistId, string $phoneHash, int $maxUpcoming, bool $direct, ?int $patientId = null): ?string
    {
        if (! $direct && $this->requests->countLivePendingForPhone($therapistId, $phoneHash, CarbonImmutable::now()) >= 1) {
            return CreateBookingRequestResult::PENDING_LIMIT;
        }

        if ($this->requests->countUpcomingOnlineForPhone($therapistId, $phoneHash, $this->clock->nowFor($therapistId)) >= $maxUpcoming) {
            return CreateBookingRequestResult::UPCOMING_LIMIT;
        }

        // Same cap per patient, whoever books for them: a guardian's phone and the patient's own phone
        // share one allowance, so the portal and the public link cannot add up to more than the limit.
        if ($patientId !== null && $this->requests->countUpcomingOnlineForPatient($therapistId, $patientId, $this->clock->nowFor($therapistId)) >= $maxUpcoming) {
            return CreateBookingRequestResult::UPCOMING_LIMIT;
        }

        return null;
    }
}
