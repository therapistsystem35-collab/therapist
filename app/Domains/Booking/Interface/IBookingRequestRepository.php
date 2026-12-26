<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface;

use App\Domains\Booking\Models\BookingRequest;
use Carbon\CarbonImmutable;

interface IBookingRequestRepository
{
    /**
     * Eloquent create, so the encrypted casts apply (spec 15.5.1).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): BookingRequest;

    public function findByIdempotencyKey(string $storedKey): ?BookingRequest;

    /**
     * The request a manage link points at (spec 13.2). The caller passes the sha256 of the token.
     */
    public function findByTokenHash(string $tokenHash): ?BookingRequest;

    public function findById(int $id): ?BookingRequest;

    /**
     * Row lock for a decision (spec 11.1.2, 11.3). Call inside a transaction.
     */
    public function findForUpdate(int $id): ?BookingRequest;

    /**
     * Eloquent save, so the encrypted casts apply.
     */
    public function save(BookingRequest $request): BookingRequest;

    /**
     * Pending requests that can still be answered (`expires_at` in the future) for one phone.
     */
    public function countLivePendingForPhone(int $therapistId, string $phoneHash, CarbonImmutable $now): int;

    /**
     * Pending requests that can still be answered, on one therapist's link.
     */
    public function countLivePendingForTherapist(int $therapistId, CarbonImmutable $now): int;

    /**
     * Accepted online bookings held by this phone whose appointment is still scheduled and starts
     * after $nowLocal (practice local wall clock). Direct confirms and accepts count alike. Held: the
     * requester's phone, or once the clinic moved the appointment to another patient, that patient's.
     */
    public function countUpcomingOnlineForPhone(int $therapistId, string $phoneHash, CarbonImmutable $nowLocal): int;

    /**
     * Accepted online bookings whose appointment is held by this patient, still scheduled and starting
     * after $nowLocal (practice local wall clock), whichever phone booked them.
     */
    public function countUpcomingOnlineForPatient(int $therapistId, int $patientId, CarbonImmutable $nowLocal): int;

    /**
     * Requests of every status created within [$from, $to): direct confirms and pending requests alike.
     */
    public function countCreatedBetween(int $therapistId, CarbonImmutable $from, CarbonImmutable $to): int;

    /**
     * Public link requests (never the patient panel) created within [$from, $to) by outcome: bookings are
     * accepted ones (direct confirms and later cancelled ones included), waiting are pending, declined are
     * rejected or expired. Void and cancelled by the patient are in none.
     *
     * @return array{bookings: int, waiting: int, declined: int}
     */
    public function countPublicLinkOutcomesBetween(int $therapistId, CarbonImmutable $from, CarbonImmutable $to): array;
}
