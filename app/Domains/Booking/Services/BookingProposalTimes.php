<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Appointments\Support\LevantineArabicDate;
use App\Domains\Booking\DTO\SlotData;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Support\BookingPatientDate;
use Carbon\CarbonImmutable;

/**
 * The days and times the therapist may propose for one pending request: what the public page would offer at
 * the request's location and length, without the request's own hold, the time already asked for, or a time
 * the patient has an appointment at. While a proposal waits, the time already proposed is left out
 * instead, and the time asked for stays: choosing it withdraws the proposal. The propose action checks the
 * choice again under the lock.
 */
final class BookingProposalTimes
{
    public function __construct(
        private readonly IBookingRequestRepository $requests,
        private readonly IAvailabilityService $availability,
        private readonly BookingPatientOverlap $overlap,
    ) {}

    /**
     * @return array{days: list<array{value: string, label: string}>, date: ?string, slots: list<array{value: string, label: string}>}|null null when the request is not this therapist's open one
     */
    public function for(int $therapistId, int $requestId, ?string $date): ?array
    {
        $request = $this->requests->findById($requestId);

        if ($request === null || (int) $request->therapist_id !== $therapistId
            || ! in_array($request->status, [BookingRequestStatus::Pending, BookingRequestStatus::TimeProposed], true)) {
            return null;
        }

        $locationId = (int) $request->therapist_location_id;
        $arabic = app()->getLocale() === 'ar';
        $asked = $request->date->toDateString();
        // The time the request holds now: the one asked for, or the one proposed.
        $held = $request->heldDate();
        $heldTime = $request->heldTime();

        $days = $this->availability->availableDates($therapistId, $locationId, $request->patient_type, '1970-01-01', '9999-12-31');

        // The day asked for, or proposed, may be full only because of this request's own hold: still worth a look.
        foreach (array_unique([$asked, $held]) as $own) {
            if (! in_array($own, $days, true) && $own >= CarbonImmutable::now()->toDateString()) {
                $days[] = $own;
                sort($days);
            }
        }

        $day = in_array($date, $days, true) ? $date : (in_array($asked, $days, true) ? $asked : ($days[0] ?? null));
        $slots = $day === null ? [] : $this->availability->slotsForDate(new SlotQueryData(
            $therapistId,
            $locationId,
            $day,
            $request->patient_type,
            excludeBookingRequestId: (int) $request->id,
            durationMin: (int) $request->duration_min,
        ));

        $slots = array_filter($slots, fn (SlotData $slot): bool => ! ($day === $held && $slot->startTime === $heldTime)
            && ($request->patient_id === null || ! $this->overlap->has($therapistId, (int) $request->patient_id, $day, $slot->startTime, (int) $request->duration_min)));

        return [
            'days' => array_map(static function (string $value) use ($arabic): array {
                $day = CarbonImmutable::parse($value);

                return ['value' => $value, 'label' => $arabic ? BookingPatientDate::day($day, 'ar') : $day->format('D, M j')];
            }, $days),
            'date' => $day,
            'slots' => array_values(array_map(static function (SlotData $slot) use ($arabic): array {
                $clock = CarbonImmutable::createFromFormat('H:i', $slot->startTime);

                return ['value' => $slot->startTime, 'label' => $arabic ? LevantineArabicDate::time($clock) : $clock->format('g:i A')];
            }, $slots)),
        ];
    }
}
