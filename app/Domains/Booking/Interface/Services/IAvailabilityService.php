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
     * the slots slotsForDate() would return.
     */
    public function isSlotAvailable(SlotQueryData $query, string $startTime): bool;

    /**
     * Dates (Y-m-d) between $fromDate and $toDate, inclusive, with at least one
     * slot. Clamped to today and the booking horizon.
     *
     * @return list<string>
     */
    public function availableDates(int $therapistId, int $locationId, BookingPatientType $patientType, string $fromDate, string $toDate): array;

    /**
     * First date with a slot from today to the end of the horizon, or null.
     */
    public function nextAvailableDate(int $therapistId, int $locationId, BookingPatientType $patientType): ?string;

    /**
     * The first $limit slots of the query's date that start after $afterTime.
     *
     * @return list<SlotData>
     */
    public function nextSlots(SlotQueryData $query, string $afterTime, int $limit = 3): array;

    /**
     * slotsForDate() plus why the day is closed or how many candidates each
     * rule rejected. For the booking:slots dev command and tests.
     */
    public function diagnose(SlotQueryData $query): AvailabilityDiagnostics;
}
