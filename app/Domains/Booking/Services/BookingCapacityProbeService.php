<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Interface\IBookingOccupancyRepository;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\IBookingSettingsRepository;
use App\Domains\Booking\Interface\ILocationSettingsRepository;
use App\Domains\Booking\Models\BookingRequest;
use Carbon\CarbonImmutable;

/**
 * Would a manual appointment take a place that online booking counts on (spec 10.12, edge 3)?
 *
 * A warning only, never a block: the caller shows "Save anyway". It looks at the one location,
 * counts scheduled and completed appointments plus live holds (OTP verified pending requests only) at every moment of the
 * new interval, buffer included, and says so when one more would be over the location's capacity.
 * Pending requests that no longer fit then show as conflicts in the sheet (computed live there).
 *
 * With the booking switch off it still probes while requests sent before wait for an answer: they stay
 * actionable (edge 11), so a manual appointment must not fill their time unwarned (spec 10.13). Silent
 * when the feature flag is off, the therapist has no booking setup, booking is off with nothing waiting
 * (no place is promised to anyone), or the location is not offered (its requests are conflicts, edge 9).
 */
final class BookingCapacityProbeService
{
    public function __construct(
        private readonly IBookingSettingsRepository $settings,
        private readonly ILocationSettingsRepository $locations,
        private readonly IBookingOccupancyRepository $occupancy,
        private readonly IBookingRequestRepository $requests,
        private readonly IAppointmentClock $clock,
    ) {}

    /**
     * @param  int|null  $excludeAppointmentId  the appointment being edited, so it does not count against itself
     * @return array{capacity: int, appointments: int, holds: int, peak: int}|null null when nothing is exceeded
     */
    public function probe(int $therapistId, ?int $locationId, string $date, string $time, int $durationMin, ?int $excludeAppointmentId = null): ?array
    {
        if (! (bool) config('booking.enabled') || $locationId === null) {
            return null;
        }

        $settings = $this->settings->findForTherapist($therapistId);
        $location = $this->locations->settingsByLocation($therapistId)->get($locationId);

        if ($settings === null || $location === null || ! $location->offered) {
            return null;
        }

        if (! $settings->enabled && $this->requests->countLivePendingForTherapist($therapistId, CarbonImmutable::now()) === 0) {
            return null;
        }

        $zone = $this->clock->practiceZone($therapistId);
        $bufferSeconds = max(0, (int) $settings->buffer_min) * 60;
        $start = $this->clock->localToInstant($date, $this->hhmm($time), $zone)->getTimestamp();
        $end = $start + max(1, $durationMin) * 60 + $bufferSeconds;

        $from = CarbonImmutable::parse($date)->subDay()->toDateString();
        $to = CarbonImmutable::parse($date)->addDay()->toDateString();

        $intervals = [];

        foreach ($this->occupancy->occupyingAppointmentsBetween($therapistId, $from, $to) as $appointment) {
            /** @var AppointmentSchedule $appointment */
            if ((int) $appointment->id === (int) $excludeAppointmentId || (int) $appointment->therapist_location_id !== $locationId) {
                continue;
            }

            $s = $this->clock->startAt($appointment, $zone)->getTimestamp();
            $intervals[] = ['kind' => 'appointment', 'start' => $s, 'end' => $s + max(1, (int) $appointment->duration) * 60 + $bufferSeconds];
        }

        foreach ($this->occupancy->activeHoldsBetween($therapistId, $from, $to, CarbonImmutable::now(), null) as $hold) {
            /** @var BookingRequest $hold */
            if ((int) $hold->therapist_location_id !== $locationId) {
                continue;
            }

            $s = $this->clock->localToInstant($hold->date->toDateString(), $this->hhmm((string) $hold->start_time), $zone)->getTimestamp();
            $intervals[] = ['kind' => 'hold', 'start' => $s, 'end' => $s + max(1, (int) $hold->duration_min) * 60 + $bufferSeconds];
        }

        $touching = array_values(array_filter($intervals, fn (array $i): bool => $i['start'] < $end && $i['end'] > $start));

        // The count only changes where an interval starts, so those instants are enough.
        $points = [$start];
        foreach ($touching as $i) {
            if ($i['start'] > $start && $i['start'] < $end) {
                $points[] = $i['start'];
            }
        }

        $peak = 0;
        foreach ($points as $at) {
            $count = count(array_filter($touching, fn (array $i): bool => $i['start'] <= $at && $i['end'] > $at));
            $peak = max($peak, $count);
        }

        $capacity = max(1, (int) $location->capacity);

        if ($peak + 1 <= $capacity) {
            return null;
        }

        return [
            'capacity' => $capacity,
            'appointments' => count(array_filter($touching, fn (array $i): bool => $i['kind'] === 'appointment')),
            'holds' => count(array_filter($touching, fn (array $i): bool => $i['kind'] === 'hold')),
            'peak' => $peak,
        ];
    }

    private function hhmm(string $time): string
    {
        return substr($time, 0, 5);
    }
}
