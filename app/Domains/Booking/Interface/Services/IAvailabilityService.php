<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface\Services;

use App\Domains\Booking\DTO\SlotData;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Support\AvailabilityDiagnostics;

/**
 * Online booking slots (spec 6). One set of rules for the public page, the
 * patient panel and the submit and accept re-checks. Read only, and it never
 * throws for "nothing available": every closed case is an empty result.
 */
interface IAvailabilityService
{
    /**
     * @return list<SlotData>
     */
    public function slotsForDate(SlotQueryData $query): array;

    /**
     * Same rules as slotsForDate(): true only when $startTime (H:i) is one of
     * the slots slotsForDate() would return. A re-check ($query->isRecheck)
     * tests the exact start, whether or not today's step grid offers it.
     */
    public function isSlotAvailable(SlotQueryData $query, string $startTime): bool;

    /**
     * Why $startTime cannot be booked: one of the AvailabilityDiagnostics::REFUSAL_* values.
     */
    public function refusal(SlotQueryData $query, string $startTime): string;

    /**
     * Dates (Y-m-d) between $fromDate and $toDate, inclusive, with at least one
     * slot. Clamped to today and the booking horizon.
     *
     * @return list<string>
     */
    public function availableDates(int $therapistId, int $locationId, BookingPatientType $patientType, string $fromDate, string $toDate, ?int $excludeAppointmentId = null): array;

    /**
     * The first slot from today to the end of the horizon for each type, at that type's own session
     * length and start spacing, or null when it has none. One load serves every type.
     *
     * @param  list<BookingPatientType>  $types
     * @return array<string, SlotData|null> patient type value => first slot
     */
    public function firstSlotByType(int $therapistId, int $locationId, array $types): array;

    /**
     * Up to $limit slots to offer instead of $aroundTime on the query's date: that day's free times
     * nearest to it first, earlier or later, then the next days' times in order, within the horizon.
     *
     * @return list<SlotData>
     */
    public function nearestSlots(SlotQueryData $query, string $aroundTime, int $limit = 3): array;

    /**
     * slotsForDate() plus why the day is closed or how many candidates each
     * rule rejected. For the booking:slots dev command and tests.
     */
    public function diagnose(SlotQueryData $query): AvailabilityDiagnostics;
}
