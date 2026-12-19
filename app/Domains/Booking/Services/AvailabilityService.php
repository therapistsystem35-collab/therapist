<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentSource;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Booking\DTO\SlotData;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Repositories\BookingOccupancyRepository;
use App\Domains\Booking\Repositories\BookingSettingsRepository;
use App\Domains\Booking\Repositories\LocationSettingsRepository;
use App\Domains\Booking\Repositories\WorkingHoursRepository;
use App\Domains\Booking\Support\AvailabilityContext;
use App\Domains\Booking\Support\AvailabilityDiagnostics as D;
use App\Domains\Booking\Support\BookingZoneLabel;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;

/**
 * Availability engine (spec 6). Loads a date range in a fixed number of
 * queries, then decides each candidate start in memory with one evaluator, so
 * slotsForDate(), isSlotAvailable() and availableDates() can never disagree.
 *
 * Instants come from AppointmentClock in the therapist's current practice
 * zone; no DST logic lives here. Nothing is written.
 */
final class AvailabilityService implements IAvailabilityService
{
    private const int DAY = 86_400;

    public function __construct(
        private readonly BookingSettingsRepository $settings,
        private readonly LocationSettingsRepository $locations,
        private readonly WorkingHoursRepository $hours,
        private readonly BookingOccupancyRepository $occupancy,
        private readonly AppointmentClock $clock,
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

    public function availableDates(int $therapistId, int $locationId, BookingPatientType $patientType, string $fromDate, string $toDate, ?int $excludeAppointmentId = null): array
    {
        if (! $this->isDate($fromDate) || ! $this->isDate($toDate)) {
            return [];
        }

        $context = $this->load($therapistId, $locationId, $patientType, $fromDate, $toDate, null, excludeAppointmentId: $excludeAppointmentId);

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

    public function firstSlotByType(int $therapistId, int $locationId, array $types): array
    {
        $first = [];

        foreach ($types as $type) {
            $first[$type->value] = null;
        }

        if ($types === []) {
            return $first;
        }

        // One load for every type: occupancy, hours and blocks do not depend on it. The load clamps both
        // ends to today and the horizon.
        $context = $this->load($therapistId, $locationId, $types[0], '1970-01-01', '9999-12-31', null);

        if (is_string($context)) {
            return $first;
        }

        foreach ($types as $type) {
            $session = $context->sessions[$type->value];
            $typed = $context->withSession($session['duration'], $session['step']);

            for ($day = CarbonImmutable::parse($typed->fromDate); $day->toDateString() <= $typed->toDate; $day = $day->addDay()) {
                $slots = $this->evaluateDay($typed, $day->toDateString(), null, true)->slots;

                if ($slots !== []) {
                    $first[$type->value] = $slots[0];

                    break;
                }
            }
        }

        return $first;
    }

    public function nearestSlots(SlotQueryData $query, string $aroundTime, int $limit = 3): array
    {
        $around = $this->normaliseTime($aroundTime);

        if ($around === null || $limit < 1 || ! $this->isDate($query->date)) {
            return [];
        }

        // Times offered to a patient meet every rule a new request meets, so this is never a re-check.
        $context = $this->load(
            $query->therapistId,
            $query->therapistLocationId,
            $query->patientType,
            $query->date,
            '9999-12-31',
            $query->excludeBookingRequestId,
            durationMin: $query->durationMin,
            excludeAppointmentId: $query->excludeAppointmentId,
        );

        if (is_string($context)) {
            return [];
        }

        // The same day first, nearest to the asked time either way; a tie goes to the earlier time.
        $target = $this->minutes($around);
        $sameDay = $query->date >= $context->fromDate
            ? array_values(array_filter(
                $this->evaluateDay($context, $query->date, null, false)->slots,
                fn (SlotData $slot): bool => $slot->startTime !== $around,
            ))
            : [];

        usort($sameDay, fn (SlotData $a, SlotData $b): int => [abs($this->minutes($a->startTime) - $target), $a->startTime]
            <=> [abs($this->minutes($b->startTime) - $target), $b->startTime]);

        $picked = array_slice($sameDay, 0, $limit);

        // Then the next days in order, up to the end of the horizon.
        $next = CarbonImmutable::parse(max($query->date, $context->fromDate))->addDay();

        for ($day = $next; count($picked) < $limit && $day->toDateString() <= $context->toDate; $day = $day->addDay()) {
            foreach ($this->evaluateDay($context, $day->toDateString(), null, false)->slots as $slot) {
                $picked[] = $slot;

                if (count($picked) === $limit) {
                    break;
                }
            }
        }

        return $picked;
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
            $query->durationMin,
            $query->excludeAppointmentId,
        );

        if (is_string($context)) {
            return D::closed($context);
        }

        // A re-check tests the exact start the patient asked for, on or off today's step grid.
        return $this->evaluateDay($context, $query->date, $onlyStart, false, exactStart: $query->isRecheck);
    }

    /**
     * Why a time cannot be booked, for the patient's message: invalid, past, too_soon, too_far,
     * outside_hours, or taken for everything about the therapist's calendar.
     */
    public function refusal(SlotQueryData $query, string $startTime): string
    {
        $start = $this->normaliseTime($startTime);

        if ($start === null || ! $this->isDate($query->date)) {
            return D::REFUSAL_INVALID;
        }

        $zone = $this->clock->practiceZone($query->therapistId);

        if ($this->clock->localToInstant($query->date, $start, $zone)->lte(CarbonImmutable::now())) {
            return D::REFUSAL_PAST;
        }

        $day = $this->evaluate($query, $start);

        if ($day->closedReason === null && $day->rejected === []) {
            // The step grid never visited it: off the grid, or outside the hours. The exact start tells which.
            $exact = $this->evaluate(new SlotQueryData(
                $query->therapistId, $query->therapistLocationId, $query->date, $query->patientType,
                $query->excludeBookingRequestId, true, $query->durationMin, $query->excludeAppointmentId,
            ), $start);

            return match (true) {
                $exact->slots !== [] => D::REFUSAL_INVALID,
                isset($exact->rejected[D::REJECT_RANGE]) => D::REFUSAL_OUTSIDE_HOURS,
                default => D::REFUSAL_TAKEN,
            };
        }

        return match (true) {
            $day->closedReason === D::CLOSED_DATE_RANGE => D::REFUSAL_TOO_FAR,
            $day->closedReason === D::CLOSED_NO_HOURS, isset($day->rejected[D::REJECT_RANGE]) => D::REFUSAL_OUTSIDE_HOURS,
            isset($day->rejected[D::REJECT_NOTICE]) => D::REFUSAL_TOO_SOON,
            default => D::REFUSAL_TAKEN,
        };
    }

    /**
     * @param  int|null  $durationMin  the session length to test; null takes the setting for the patient type
     * @return AvailabilityContext|string the context, or the reason the range is closed
     */
    private function load(int $therapistId, int $locationId, BookingPatientType $patientType, string $fromDate, string $toDate, ?int $excludeRequestId, bool $isRecheck = false, ?int $durationMin = null, ?int $excludeAppointmentId = null): AvailabilityContext|string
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

        if ($therapist === null || ! $therapist->is_active) {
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

        // A location with its own daily limit counts only its own bookings against it.
        $ownCap = $locationSettings->daily_cap !== null;
        $settings = $settings->at($locationSettings);

        $zone = $this->clock->practiceZone($therapistId);
        $now = CarbonImmutable::now($zone);
        $today = $now->toDateString();
        $lastDate = $now->startOfDay()->addDays($settings->horizon_days)->toDateString();

        // The horizon limits how far ahead a patient may ask. A re-check of a request already made skips
        // its end, so shrinking the horizon later does not void what was asked for. Past dates never pass.
        $from = max($fromDate, $today);
        $to = $isRecheck ? $toDate : min($toDate, $lastDate);

        if ($from > $to) {
            return D::CLOSED_DATE_RANGE;
        }

        $sessions = [];

        foreach (BookingPatientType::cases() as $type) {
            $length = $type === BookingPatientType::Returning
                ? (int) $settings->returning_duration_min
                : (int) $settings->new_duration_min;
            $sessions[$type->value] = ['duration' => $length, 'step' => $settings->effectiveSlotStepMin($length)];
        }

        $duration = $durationMin !== null && $durationMin > 0 ? $durationMin : $sessions[$patientType->value]['duration'];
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
            if ($excludeAppointmentId !== null && (int) $appointment->id === $excludeAppointmentId) {
                continue;
            }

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

            if ($appointment->source === AppointmentSource::OnlineBooking && (! $ownCap || $atThisLocation)) {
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

            if (! $ownCap || (int) $hold->therapist_location_id === $locationId) {
                $dailyOnline[$date] = ($dailyOnline[$date] ?? 0) + 1;
            }
        }

        $blocks = $this->occupancy->blocksBetween($therapistId, $locationId, $from, $to)
            ->map(fn (BookingBlock $block): array => $this->blockInterval($block, $zone))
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
            sessions: $sessions,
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

    /**
     * A block without times covers whole days, from its start date to its end date. A block with times is
     * one continuous stretch from its start date and time to its end date and time: from Monday 14:00 to
     * Wednesday 10:00 is Monday afternoon, all of Tuesday and Wednesday morning, not 14:00 to 10:00 on each
     * day. A block on one date is that date's hours, as before.
     *
     * @return array{start_date: string, end_date: string, start: ?int, end: ?int}
     */
    private function blockInterval(BookingBlock $block, string $zone): array
    {
        $startDate = $block->start_date->toDateString();
        $endDate = $block->end_date->toDateString();
        $timed = $block->start_time !== null && $block->end_time !== null;

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'start' => $timed ? $this->clock->localToInstant($startDate, substr((string) $block->start_time, 0, 5), $zone)->getTimestamp() : null,
            'end' => $timed ? $this->clock->localToInstant($endDate, substr((string) $block->end_time, 0, 5), $zone)->getTimestamp() : null,
        ];
    }

    // ─── Evaluation (pure, in memory) ────────────────────────────────────────

    /**
     * Every candidate start of one day goes through the same ordered rules. The
     * first rule that fails is the one counted in the diagnostics.
     *
     * With $exactStart, $onlyStart is tested as it is, whether or not the step grid of the range would
     * offer it: a re-check of a request made before the spacing changed.
     */
    private function evaluateDay(AvailabilityContext $c, string $date, ?string $onlyStart, bool $stopAtFirst, bool $exactStart = false): D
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

        usort($ranges, fn (array $a, array $b): int => $a['start'] <=> $b['start']);

        if ($exactStart && $onlyStart !== null) {
            // The range the start falls in decides; outside every range it does not fit.
            $reason = D::REJECT_RANGE;

            foreach ($ranges as $range) {
                $rangeStart = $this->clock->localToInstant($date, $range['start'], $c->zone)->getTimestamp();
                $rangeEnd = $this->clock->localToInstant($date, $range['end'], $c->zone)->getTimestamp();
                $why = $this->rejectReason($c, $date, $onlyStart, $rangeStart, $rangeEnd, $minStart, $span, $fullDayBlocked, $blockIntervals, $here, $elsewhere);

                if ($why === null) {
                    return new D([$this->slot($c, $date, $onlyStart)], null, []);
                }

                if ($why !== D::REJECT_RANGE) {
                    $reason = $why;
                }
            }

            return new D([], null, [$reason => 1]);
        }

        $slots = [];
        $rejected = [];
        $seen = [];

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

                $slots[] = $this->slot($c, $date, $time);

                if ($stopAtFirst) {
                    return new D($slots, null, $rejected);
                }
            }
        }

        return new D($slots, null, $rejected);
    }

    private function slot(AvailabilityContext $c, string $date, string $time): SlotData
    {
        $start = $this->clock->localToInstant($date, $time, $c->zone);

        return new SlotData(
            date: $date,
            startTime: $time,
            endTime: $start->addSeconds($c->durationMin * 60)->setTimezone($c->zone)->format('H:i'),
            durationMin: $c->durationMin,
            partOfDay: SlotData::partOfDayFor($time),
            zoneLabel: $c->zoneLabel,
        );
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
     * Whether a whole day block covers the date, and the timed blocks that reach into it.
     *
     * @return array{0: bool, 1: list<array{start: int, end: int}>}
     */
    private function blocksForDay(AvailabilityContext $c, string $date): array
    {
        $intervals = [];

        foreach ($c->blocks as $block) {
            if ($date < $block['start_date'] || $date > $block['end_date']) {
                continue;
            }

            if ($block['start'] === null || $block['end'] === null) {
                return [true, []];
            }

            $intervals[] = ['start' => $block['start'], 'end' => $block['end']];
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
        return BookingZoneLabel::for($zone);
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
