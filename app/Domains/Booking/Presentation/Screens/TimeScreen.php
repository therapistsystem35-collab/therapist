<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation\Screens;

use App\Domains\Booking\DTO\BookingFlowContext;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Presentation\BookingHeaderData;
use App\Domains\Booking\Presentation\BookingScreenParts;
use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Booking\Support\BookingPatientDate;
use App\Domains\Booking\Support\BookingZoneLabel;
use App\Domains\Therapists\Models\TherapistLocation;
use Carbon\CarbonImmutable;

/**
 * Step 3: the month calendar (Monday first), the picked day and its times grouped by part of the day.
 * The same props serve the whole page and the times under the calendar for one day.
 */
final class TimeScreen
{
    public function __construct(
        private readonly IAvailabilityService $availability,
        private readonly BookingPublicPageService $pages,
        private readonly BookingHeaderData $headers,
        private readonly BookingScreenParts $parts,
    ) {}

    /**
     * @param  string  $requested  the day asked for (Y-m-d), or ''
     * @param  string  $monthParam  the month asked for (Y-m), or ''
     * @return array<string, mixed>
     */
    public function present(BookingFlowContext $flow, BookingPatientType $type, TherapistLocation $location, string $requested, string $monthParam, ?string $notice): array
    {
        $therapistId = $flow->therapistId;
        $zone = $flow->zone;
        $today = CarbonImmutable::now($zone)->startOfDay();
        $last = $today->addDays((int) $flow->settings->horizon_days);
        $available = $this->availability->availableDates($therapistId, (int) $location->id, $type, $today->toDateString(), $last->toDateString());
        $availableSet = array_flip($available);

        // The month on screen: asked for, else the month of the asked day, else the first month. Never
        // before this month or after the month the booking horizon ends in.
        $firstMonth = $today->startOfMonth();
        $lastMonth = $last->startOfMonth();

        if (preg_match('/^\d{4}-\d{2}$/', $monthParam) === 1) {
            $month = CarbonImmutable::createFromFormat('!Y-m', $monthParam, $zone);
        } elseif (isset($availableSet[$requested])) {
            $month = CarbonImmutable::parse($requested, $zone)->startOfMonth();
        } else {
            $month = isset($available[0]) ? CarbonImmutable::parse($available[0], $zone)->startOfMonth() : $firstMonth;
        }

        $month = $month->lt($firstMonth) ? $firstMonth : ($month->gt($lastMonth) ? $lastMonth : $month);
        $inMonth = fn (string $day): bool => str_starts_with($day, $month->format('Y-m'));

        // The picked day: the asked one when it has times, else the first day with times in this month.
        $date = isset($availableSet[$requested]) && ($monthParam === '' || $inMonth($requested))
            ? $requested
            : (collect($available)->first($inMonth) ?? ($monthParam === '' ? ($available[0] ?? null) : null));

        $slots = $date !== null
            ? $this->availability->slotsForDate(new SlotQueryData($therapistId, (int) $location->id, $date, $type))
            : [];

        $grouped = ['morning' => [], 'afternoon' => [], 'evening' => []];
        foreach ($slots as $slot) {
            $grouped[$slot->partOfDay][] = BookingScreenParts::slot($slot);
        }

        // The next day with times after the one on screen.
        $after = $date ?? $month->subDay()->endOfMonth()->toDateString();
        $next = collect($available)->first(fn (string $day): bool => $day > $after);
        $multiple = $this->pages->offeredCount($therapistId) > 1;
        $changeUrl = $multiple ? route('booking.public.location', ['slug' => $flow->slug], false) : null;
        $clinicPhone = $this->pages->clinicPhoneInternational($flow->therapist, $location);

        return [
            'slug' => $flow->slug,
            'progress' => $this->parts->progress($flow, 'time'),
            'therapist' => BookingScreenParts::displayTherapist($flow->therapist),
            'location' => BookingScreenParts::place($location),
            'multipleLocations' => $multiple,
            'headerMode' => 'chosen',
            'headerLocation' => BookingScreenParts::place($location),
            'headerChangeUrl' => $changeUrl,
            'calendar' => $this->calendar($month, $today, $last, $availableSet, $date, $firstMonth, $lastMonth),
            'date' => $date,
            'dateCarbon' => $date !== null ? BookingScreenParts::day(CarbonImmutable::parse($date)) : null,
            'dateShort' => $date !== null ? BookingPatientDate::shortDay(CarbonImmutable::parse($date)) : null,
            'grouped' => $grouped,
            // Back from details lands here with the time still in the session: show it picked (spec 7.2).
            'selectedTime' => $date !== null && $date === $flow->state->date() ? $flow->state->time() : null,
            'nextDate' => $next !== null ? ['date' => $next, 'carbon' => BookingScreenParts::day(CarbonImmutable::parse($next)), 'month' => substr($next, 0, 7)] : null,
            'duration' => $slots[0]->durationMin ?? ($type === BookingPatientType::Returning ? $flow->settings->returning_duration_min : $flow->settings->new_duration_min),
            'zoneLabel' => $slots[0]->zoneLabel ?? BookingZoneLabel::for($zone),
            'hasAny' => $available !== [],
            'horizonDays' => (int) $flow->settings->horizon_days,
            'clinicPhone' => $clinicPhone,
            'notice' => $notice,
            ...BookingScreenParts::closing($flow->therapist, $this->headers->chosen($flow->therapist, $location, $changeUrl), $clinicPhone),
        ];
    }

    /**
     * One month, Monday first, as weeks of seven days. A day is open only when it has times.
     *
     * @param  array<string, int>  $availableSet
     * @return array{label: string, hasBeyond: bool, month: string, prev: ?string, next: ?string, weekdays: list<string>, weeks: list<list<array{date: string, day: int, inMonth: bool, open: bool, today: bool, past: bool, beyond: bool, selected: bool, label: string}>>}
     */
    private function calendar(CarbonImmutable $month, CarbonImmutable $today, CarbonImmutable $last, array $availableSet, ?string $date, CarbonImmutable $firstMonth, CarbonImmutable $lastMonth): array
    {
        $start = $month->startOfWeek(CarbonImmutable::MONDAY);
        $end = $month->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY);
        $days = [];

        for ($d = $start; $d->lte($end); $d = $d->addDay()) {
            $key = $d->toDateString();
            $days[] = [
                'date' => $key,
                'day' => (int) $d->day,
                'inMonth' => $d->month === $month->month,
                'open' => $d->month === $month->month && isset($availableSet[$key]),
                'today' => $key === $today->toDateString(),
                'past' => $key < $today->toDateString(),
                // Past the booking horizon: not closed, just not open for booking yet.
                'beyond' => $key > $last->toDateString(),
                'selected' => $key === $date,
                'label' => BookingPatientDate::day($d),
            ];
        }

        return [
            'label' => BookingPatientDate::monthYear($month),
            'hasBeyond' => collect($days)->contains(fn (array $day): bool => $day['inMonth'] && $day['beyond']),
            'month' => $month->format('Y-m'),
            'prev' => $month->gt($firstMonth) ? $month->subMonth()->format('Y-m') : null,
            'next' => $month->lt($lastMonth) ? $month->addMonth()->format('Y-m') : null,
            'weekdays' => array_map(fn (int $i): string => $start->addDays($i)->isoFormat('dd'), range(0, 6)),
            // A week that is all behind today has nothing to pick: it is left out, so this month opens on
            // the days that matter.
            'weeks' => array_values(array_filter(array_chunk($days, 7), fn (array $week): bool => ! $week[6]['past'])),
        ];
    }
}
