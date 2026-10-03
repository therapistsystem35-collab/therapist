<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentSource;
use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\DTO\SlotData;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Interface\IBookingOccupancyRepository;
use App\Domains\Booking\Interface\IBookingSettingsRepository;
use App\Domains\Booking\Interface\ILocationSettingsRepository;
use App\Domains\Booking\Interface\IWorkingHoursRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Support\AvailabilityContext;
use App\Domains\Booking\Support\AvailabilityDiagnostics as D;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;

/**
 * Availability engine (spec 6). Loads a date range in a fixed number of
 * queries, then decides each candidate start in memory with one evaluator, so
 * slotsForDate(), isSlotAvailable() and availableDates() can never disagree.
 *
 * Instants come from IAppointmentClock in the therapist's current practice
 * zone; no DST logic lives here. Nothing is written.
 */
final class AvailabilityService implements IAvailabilityService
{
    private const int DAY = 86_400;

    public function __construct(
        private readonly IBookingSettingsRepository $settings,
        private readonly ILocationSettingsRepository $locations,
        private readonly IWorkingHoursRepository $hours,
        private readonly IBookingOccupancyRepository $occupancy,
        private readonly IAppointmentClock $clock,
    ) {}

    public function slotsForDate(SlotQueryData $query): array
    {
        return $this->diagnose($query)->slots;
    }

    public function isSlotAvailable(SlotQueryData $query, string $startTime): bool
    {
        $start = $this->normaliseTime($startTime);

        if ($start === null) {
            return false;
        }

        return $this->evaluate($query, $start)->slots !== [];
    }

    public function availableDates(int $therapistId, int $locationId, BookingPatientType $patientType, string $fromDate, string $toDate): array
    {
        if (! $this->isDate($fromDate) || ! $this->isDate($toDate)) {
            return [];
        }

        $context = $this->load($therapistId, $locationId, $patientType, $fromDate, $toDate, null);

        if (is_string($context)) {
            return [];
        }

        $dates = [];

        for ($day = CarbonImmutable::parse($context->fromDate); $day->toDateString() <= $context->toDate; $day = $day->addDay()) {
            $date = $day->toDateString();

            if ($this->evaluateDay($context, $date, null, true)->slots !== []) {
                $dates[] = $date;
            }
        }

        return $dates;
    }

    public function nextAvailableDate(int $therapistId, int $locationId, BookingPatientType $patientType): ?string
    {
        // The load clamps both ends to today and the horizon.
        return $this->availableDates($therapistId, $locationId, $patientType, '1970-01-01', '9999-12-31')[0] ?? null;
    }

    public function nextSlots(SlotQueryData $query, string $afterTime, int $limit = 3): array
    {
        $after = $this->normaliseTime($afterTime);

        if ($after === null || $limit < 1) {
            return [];
        }

        $later = array_filter($this->slotsForDate($query), fn (SlotData $slot): bool => $slot->startTime > $after);

        return array_slice(array_values($later), 0, $limit);
    }

    public function diagnose(SlotQueryData $query): D
    {
        return $this->evaluate($query, null);
    }

    // ─── Loading ─────────────────────────────────────────────────────────────

    private function evaluate(SlotQueryData $query, ?string $onlyStart): D
    {
        if (! $this->isDate($query->date)) {
            return D::closed(D::CLOSED_BAD_INPUT);
        }

        $context = $this->load(
            $query->therapistId,
            $query->therapistLocationId,
            $query->patientType,
            $query->date,
            $query->date,
            $query->excludeBookingRequestId,
            $query->isRecheck,
        );

        if (is_string($context)) {
            return D::closed($context);
        }

        return $this->evaluateDay($context, $query->date, $onlyStart, false);
    }

    /**
     * @return AvailabilityContext|string the context, or the reason the range is closed
     */
    private function load(int $therapistId, int $locationId, BookingPatientType $patientType, string $fromDate, string $toDate, ?int $excludeRequestId, bool $isRecheck = false): AvailabilityContext|string
    {
        if (! (bool) config('booking.enabled')) {
            return D::CLOSED_FEATURE_OFF;
        }

        $settings = $this->settings->findForTherapist($therapistId);

        if ($settings === null) {
            return D::CLOSED_NO_SETTINGS;
        }

        if (! $settings->enabled && ! $isRecheck) {
            return D::CLOSED_BOOKING_OFF;
        }

        $therapist = User::query()->find($therapistId);

        if ($therapist === null) {
            return D::CLOSED_BOOKING_OFF;
        }

        // The post-expiry grace window still counts as active, same as reminders (spec 6.1.1).
        if (TherapistSubscriptionGuard::isLockedOut($therapist)) {
            return D::CLOSED_LOCKED_OUT;
        }

        // Ownership hop through therapist_profiles, soft deleted excluded (spec 5.4.6).
        $location = $this->locations->findOwnedLocation($therapistId, $locationId);
        $locationSettings = $location !== null ? $this->locations->settingsByLocation($therapistId)->get($location->id) : null;

        if ($location === null || $locationSettings === null || ! $locationSettings->offered) {
            return D::CLOSED_LOCATION;
        }

        $zone = $this->clock->practiceZone($therapistId);
        $now = CarbonImmutable::now($zone);
        $today = $now->toDateString();
        $lastDate = $now->startOfDay()->addDays($settings->horizon_days)->toDateString();

        $from = max($fromDate, $today);
        $to = min($toDate, $lastDate);

        if ($from > $to) {
            return D::CLOSED_DATE_RANGE;
        }

        $duration = $patientType === BookingPatientType::Returning
            ? $settings->returning_duration_min
            : $settings->new_duration_min;
        $buffer = max(0, (int) $settings->buffer_min);
        $bufferSeconds = $buffer * 60;

        // Occupants can reach across midnight, so read one day either side.
        $loadFrom = CarbonImmutable::parse($from)->subDay()->toDateString();
        $loadTo = CarbonImmutable::parse($to)->addDay()->toDateString();

        $here = [];
        $elsewhere = [];
        $dailyOnline = [];

        foreach ($this->occupancy->occupyingAppointmentsBetween($therapistId, $loadFrom, $loadTo) as $appointment) {
            /** @var AppointmentSchedule $appointment */
            $interval = [
                'start' => $this->clock->startAt($appointment, $zone)->getTimestamp(),
                'end' => $this->clock->endAt($appointment, $zone)->getTimestamp() + $bufferSeconds,
            ];

            $atThisLocation = (int) $appointment->therapist_location_id === $locationId
                && $appointment->location_type !== AppointmentLocationType::Private;

            if ($atThisLocation) {
                $here[] = $interval;
            } else {
                $elsewhere[] = $interval;
            }

            if ($appointment->source === AppointmentSource::OnlineBooking) {
                $date = $appointment->date->toDateString();
                $dailyOnline[$date] = ($dailyOnline[$date] ?? 0) + 1;
            }
        }

        $holdNow = CarbonImmutable::now();

        foreach ($this->occupancy->activeHoldsBetween($therapistId, $loadFrom, $loadTo, $holdNow, $excludeRequestId) as $hold) {
            /** @var BookingRequest $hold */
            $date = $hold->date->toDateString();
            $start = $this->clock->localToInstant($date, (string) $hold->start_time, $zone)->getTimestamp();
            $interval = [
                'start' => $start,
                'end' => $start + max(0, (int) $hold->duration_min) * 60 + $bufferSeconds,
            ];

            if ((int) $hold->therapist_location_id === $locationId) {
                $here[] = $interval;
            } else {
                $elsewhere[] = $interval;
            }

            $dailyOnline[$date] = ($dailyOnline[$date] ?? 0) + 1;
        }

        $blocks = $this->occupancy->blocksBetween($therapistId, $locationId, $from, $to)
            ->map(fn (BookingBlock $block): array => [
                'start_date' => $block->start_date->toDateString(),
                'end_date' => $block->end_date->toDateString(),
                'start_time' => $block->start_time !== null ? substr((string) $block->start_time, 0, 5) : null,
                'end_time' => $block->end_time !== null ? substr((string) $block->end_time, 0, 5) : null,
            ])
            ->values()
            ->all();

        return new AvailabilityContext(
            zone: $zone,
            zoneLabel: self::zoneLabel($zone),
            now: $now->getTimestamp(),
            today: $today,
            lastDate: $lastDate,
            fromDate: $from,
            toDate: $to,
            durationMin: $duration,
            bufferMin: $buffer,
            stepMin: $settings->effectiveSlotStepMin($duration),
            minNoticeHours: $isRecheck ? 0 : (int) $settings->min_notice_hours,
            capacity: max(1, (int) $locationSettings->capacity),
            dailyCap: $settings->daily_cap,
            ranges: $this->hours->rangesForLocation($therapistId, $location->id),
            blocks: $blocks,
            here: $here,
            elsewhere: $elsewhere,
            dailyOnline: $dailyOnline,
        );
    }

    // ─── Evaluation (pure, in memory) ────────────────────────────────────────

    /**
     * Every candidate start of one day goes through the same ordered rules. The
     * first rule that fails is the one counted in the diagnostics.
     */
    private function evaluateDay(AvailabilityContext $c, string $date, ?string $onlyStart, bool $stopAtFirst): D
    {
        if ($date < $c->fromDate || $date > $c->toDate) {
            return D::closed(D::CLOSED_DATE_RANGE);
        }

        $ranges = $c->ranges[CarbonImmutable::parse($date)->dayOfWeek] ?? [];

        if ($ranges === []) {
            return D::closed(D::CLOSED_NO_HOURS);
        }

        if ($c->dailyCap !== null && ($c->dailyOnline[$date] ?? 0) >= $c->dailyCap) {
            return D::closed(D::CLOSED_DAILY_CAP);
        }

        // Only occupants that can touch this day matter.
        $dayStart = $this->clock->localToInstant($date, '00:00', $c->zone)->getTimestamp() - self::DAY;
        $dayEnd = $dayStart + 3 * self::DAY;
        $near = fn (array $i): bool => $i['start'] < $dayEnd && $i['end'] > $dayStart;
        $here = array_values(array_filter($c->here, $near));
        $elsewhere = array_values(array_filter($c->elsewhere, $near));

        [$fullDayBlocked, $blockIntervals] = $this->blocksForDay($c, $date);

        $minStart = $c->now + $c->minNoticeHours * 3600;
        $span = ($c->durationMin + $c->bufferMin) * 60;
        $slots = [];
        $rejected = [];
        $seen = [];

        usort($ranges, fn (array $a, array $b): int => $a['start'] <=> $b['start']);

        foreach ($ranges as $range) {
            $rangeStart = $this->clock->localToInstant($date, $range['start'], $c->zone)->getTimestamp();
            $rangeEnd = $this->clock->localToInstant($date, $range['end'], $c->zone)->getTimestamp();

            for ($m = $this->minutes($range['start']), $endM = $this->minutes($range['end']); $m < $endM; $m += $c->stepMin) {
                $time = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);

                if (($onlyStart !== null && $time !== $onlyStart) || isset($seen[$time])) {
                    continue;
                }
                $seen[$time] = true;

                $reason = $this->rejectReason($c, $date, $time, $rangeStart, $rangeEnd, $minStart, $span, $fullDayBlocked, $blockIntervals, $here, $elsewhere);

                if ($reason !== null) {
                    $rejected[$reason] = ($rejected[$reason] ?? 0) + 1;

                    continue;
                }

                $start = $this->clock->localToInstant($date, $time, $c->zone);
                $slots[] = new SlotData(
                    date: $date,
                    startTime: $time,
                    endTime: $start->addSeconds($c->durationMin * 60)->setTimezone($c->zone)->format('H:i'),
                    durationMin: $c->durationMin,
                    partOfDay: SlotData::partOfDayFor($time),
                    zoneLabel: $c->zoneLabel,
                );

                if ($stopAtFirst) {
                    return new D($slots, null, $rejected);
                }
            }
        }

        return new D($slots, null, $rejected);
    }

    /**
     * @param  list<array{start: int, end: int}>  $blockIntervals
     * @param  list<array{start: int, end: int}>  $here
     * @param  list<array{start: int, end: int}>  $elsewhere
     */
    private function rejectReason(
        AvailabilityContext $c,
        string $date,
        string $time,
        int $rangeStart,
        int $rangeEnd,
        int $minStart,
        int $span,
        bool $fullDayBlocked,
        array $blockIntervals,
        array $here,
        array $elsewhere,
    ): ?string {
        // A wall clock that does not exist (spring gap) is never offered. A
        // repeated wall clock resolves to its first occurrence, so it is offered once.
        if ($this->clock->isNonexistentLocal($date, $time, $c->zone)) {
            return D::REJECT_DST_GAP;
        }

        $startAt = $this->clock->localToInstant($date, $time, $c->zone);
        $start = $startAt->getTimestamp();
        $end = $start + $span;

        // A session (plus buffer) that runs across a clock change would show a
        // misleading end time and length, so it is never offered: the UTC offset
        // at the start must equal the offset at the end.
        if ($startAt->getOffset() !== $startAt->addSeconds($span)->getOffset()) {
            return D::REJECT_DST_TRANSITION;
        }

        if ($start < $rangeStart || $end > $rangeEnd) {
            return D::REJECT_RANGE;
        }

        if ($start < $minStart) {
            return D::REJECT_NOTICE;
        }

        if ($fullDayBlocked || $this->overlapsAny($start, $end, $blockIntervals)) {
            return D::REJECT_BLOCK;
        }

        // The therapist cannot be in two places at once (spec 6.1.7).
        if ($this->overlapsAny($start, $end, $elsewhere)) {
            return D::REJECT_OTHER_LOCATION;
        }

        if ($this->peakOccupancy($start, $end, $here) >= $c->capacity) {
            return D::REJECT_CAPACITY;
        }

        return null;
    }

    /**
     * @return array{0: bool, 1: list<array{start: int, end: int}>}
     */
    private function blocksForDay(AvailabilityContext $c, string $date): array
    {
        $intervals = [];

        foreach ($c->blocks as $block) {
            if ($date < $block['start_date'] || $date > $block['end_date']) {
                continue;
            }

            if ($block['start_time'] === null || $block['end_time'] === null) {
                return [true, []];
            }

            // A timed block covers those hours on every day it spans.
            $intervals[] = [
                'start' => $this->clock->localToInstant($date, $block['start_time'], $c->zone)->getTimestamp(),
                'end' => $this->clock->localToInstant($date, $block['end_time'], $c->zone)->getTimestamp(),
            ];
        }

        return [false, $intervals];
    }

    /**
     * @param  list<array{start: int, end: int}>  $intervals
     */
    private function overlapsAny(int $start, int $end, array $intervals): bool
    {
        foreach ($intervals as $i) {
            if ($i['start'] < $end && $start < $i['end']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Highest number of occupants at the same moment anywhere inside
     * [$start, $end), by sweeping interval endpoints (spec 6.1.8). Counted at
     * every moment, not only at the candidate's start.
     *
     * @param  list<array{start: int, end: int}>  $intervals
     */
    private function peakOccupancy(int $start, int $end, array $intervals): int
    {
        $events = [];

        foreach ($intervals as $i) {
            if ($i['start'] < $end && $start < $i['end']) {
                $events[] = [max($i['start'], $start), 1];
                $events[] = [min($i['end'], $end), -1];
            }
        }

        // Half open intervals: an end and a start at the same instant do not overlap.
        usort($events, fn (array $a, array $b): int => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);

        $current = 0;
        $peak = 0;

        foreach ($events as [, $delta]) {
            $current += $delta;
            $peak = max($peak, $current);
        }

        return $peak;
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    public static function zoneLabel(string $zone): string
    {
        $parts = explode('/', $zone);

        return str_replace('_', ' ', (string) end($parts)).' time';
    }

    private function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time));

        return $h * 60 + $m;
    }

    private function normaliseTime(string $time): ?string
    {
        return preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/', trim($time), $m) === 1
            ? $m[1].':'.$m[2]
            : null;
    }

    private function isDate(string $date): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) !== 1) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
}
