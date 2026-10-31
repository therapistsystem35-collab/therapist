<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Booking\Actions\CreateBookingRequestAction;
use App\Domains\Booking\Actions\ResolveBookingLinkAction;
use App\Domains\Booking\Actions\SubmitBookingDetailsAction;
use App\Domains\Booking\Actions\VerifyBookingOtpAction;
use App\Domains\Booking\DTO\BookingDetailsData;
use App\Domains\Booking\DTO\BookingDetailsResult as Details;
use App\Domains\Booking\DTO\BookingLinkResolution;
use App\Domains\Booking\DTO\CreateBookingRequestData;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\DTO\VerifyBookingOtpResult as Verify;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Interface\IBookingLinkVisitRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Interface\Services\IReturningPatientMatcher;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Services\BookingOtpService;
use App\Domains\Booking\Services\BookingPhoneLimits;
use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Booking\Support\BookingFlowState;
use App\Domains\Booking\Support\BookingNextAvailable;
use App\Domains\Booking\Support\BookingPhoneFormatter;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Booking\Support\BookingTherapistName;
use App\Domains\Booking\Support\BookingZoneLabel;
use App\Domains\Users\Models\User;
use App\Support\Localization\PublicLocale;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

/**
 * The public booking pages (spec 7.1). Thin: every rule lives in an Action or Service. This class
 * resolves the link, keeps the picks in BookingFlowState, and maps results to screens.
 *
 * Steps: landing, location (more than one offered), date and time, details (returning: phone and
 * file number; new: name and phone), code (new patients, only with booking.otp_enabled), review, done.
 *
 * Submit outcomes and the screen each one gets:
 *
 *   CONFIRMED         done, "Your appointment is confirmed", manage link
 *   PENDING           done, "Request sent. The clinic will contact you to confirm.", manage link
 *   HONEYPOT          the same screen as PENDING, without a link, nothing was created
 *   ALREADY_PENDING   the same as HONEYPOT: an unproven new patient phone with a request waiting (edge 55)
 *   REPLAYED          the screen of the first submit (kept in the session), or a link free version
 *   FILE_NOT_FOUND    back to details with the neutral no match message (counts as a failed match)
 *   SLOT_UNAVAILABLE  "This time was just taken" with the next three times as buttons
 *   CLOSED            "not accepting online bookings" with the clinic phone
 *   BLOCKED           one generic message with the clinic phone, no reason
 *   NOT_VERIFIED      back to the details step
 *   PENDING_LIMIT     "you already have a request waiting", clinic phone (proven phones only)
 *   UPCOMING_LIMIT    "you have the maximum number of upcoming bookings", clinic phone (proven phones
 *                     only; an unproven new patient phone gets BLOCKED instead, spec 15.4 item 1)
 *   LINK_PAUSED       "not accepting new requests right now", clinic phone
 *   RATE_LIMITED      "too many attempts", wait time, clinic phone
 *   TURNSTILE_FAILED  back to review with a retry message
 *   INVALID_INPUT     back to the step that owns the field
 */
final class BookingPublicController
{
    public function __construct(
        private readonly ResolveBookingLinkAction $links,
        private readonly BookingPublicPageService $pages,
        private readonly IAvailabilityService $availability,
        private readonly SubmitBookingDetailsAction $details,
        private readonly VerifyBookingOtpAction $verifyOtp,
        private readonly BookingOtpService $otps,
        private readonly IReturningPatientMatcher $matcher,
        private readonly CreateBookingRequestAction $create,
        private readonly IBookingLinkVisitRepository $visits,
        private readonly IAppointmentClock $clock,
        private readonly BookingPhoneLimits $limits,
    ) {}

    // ─── Step 1: landing ─────────────────────────────────────────────────────

    public function landing(Request $request, string $slug): View|RedirectResponse|Response
    {
        $link = $this->links->execute($slug);

        if ($link->status !== BookingLinkResolution::ACTIVE) {
            return $this->notActive($link, $slug);
        }

        $therapistId = (int) $link->settings->therapist_id;
        $state = BookingFlowState::for($therapistId);
        $state->captureUtm($request->query());

        // One visit per browser session, a plain daily counter with no personal data.
        if ($state->firstVisit()) {
            $this->visits->increment($therapistId, $this->clock->nowFor($therapistId)->toDateString());
        }

        // The patient type is not known yet: the shorter session fits the most times, so its first free
        // time is the honest "from" for both.
        $shorter = (int) $link->settings->returning_duration_min <= (int) $link->settings->new_duration_min
            ? BookingPatientType::Returning
            : BookingPatientType::New;
        $locations = $this->pages->offeredLocations($therapistId, $shorter);
        $next = $this->pages->nextAvailable($locations);

        return view('booking.landing', [
            'slug' => $slug,
            'therapist' => $link->therapist,
            'locations' => $locations,
            'nextAvailable' => $next !== null ? $this->nextAvailableText($therapistId, $next, count($locations) > 1) : null,
            'clinicPhone' => $this->pages->clinicPhoneInternational($link->therapist),
            'chosen' => $state->patientType(),
        ]);
    }

    public function chooseType(Request $request, string $slug): View|RedirectResponse|Response
    {
        [$link, $state] = $this->active($slug);

        if ($this->isResponse($link)) {
            return $link;
        }

        $type = BookingPatientType::tryFrom((string) $request->input('patient_type'));

        if ($type === null) {
            return redirect()->route('booking.public.landing', ['slug' => $slug])
                ->withErrors(['patient_type' => __('booking.errors.pick_type')]);
        }

        // Another type is another session length and another details step.
        $state->setPatientType($type);

        $therapistId = (int) $link->settings->therapist_id;
        $locations = $this->pages->offeredLocationsList($therapistId);

        if ($locations === []) {
            return redirect()->route('booking.public.landing', ['slug' => $slug]);
        }

        if (count($locations) === 1) {
            // Spec 7.1 step 2: skipped and auto selected when there is one.
            $state->setLocationId((int) $locations[0]->id);

            return redirect()->route('booking.public.time', ['slug' => $slug]);
        }

        return redirect()->route('booking.public.location', ['slug' => $slug]);
    }

    // ─── Step 2: location ────────────────────────────────────────────────────

    public function location(Request $request, string $slug): View|RedirectResponse|Response
    {
        [$link, $state] = $this->active($slug);

        if ($this->isResponse($link)) {
            return $link;
        }

        if ($state->patientType() === null) {
            return redirect()->route('booking.public.landing', ['slug' => $slug]);
        }

        $therapistId = (int) $link->settings->therapist_id;
        $rows = $this->pages->offeredLocations($therapistId, $state->patientType());
        $today = $this->today($therapistId);
        $rows = array_map(fn (array $row): array => $row + [
            'nextText' => $row['nextDate'] !== null ? BookingNextAvailable::when($row['nextDate'], (string) $row['nextTime'], $today) : null,
        ], $rows);
        $nextKey = fn (array $row): string => $row['nextDate'].' '.$row['nextTime'];
        $soonest = collect($rows)->filter(fn (array $row): bool => $row['nextDate'] !== null)->sortBy($nextKey)->first();

        return view('booking.location', [
            // Marked "Soonest" when the locations differ; a tie (same day and time) marks nothing.
            'soonestId' => $soonest !== null && collect($rows)->filter(fn (array $row): bool => $row['nextDate'] !== null && $nextKey($row) === $nextKey($soonest))->count() === 1 ? (int) $soonest['location']->id : null,
            'slug' => $slug,
            'progress' => $this->progress('location', $link->settings, $state, $slug),
            'therapist' => $link->therapist,
            'rows' => $rows,
            'directions' => collect($rows)->mapWithKeys(fn (array $row): array => [$row['location']->id => $this->pages->directionsUrl($row['location'])])->all(),
            'selected' => $state->locationId(),
        ]);
    }

    public function chooseLocation(Request $request, string $slug): View|RedirectResponse|Response
    {
        [$link, $state] = $this->active($slug);

        if ($this->isResponse($link)) {
            return $link;
        }

        $therapistId = (int) $link->settings->therapist_id;
        $location = $this->pages->offeredLocation($therapistId, is_numeric($request->input('location_id')) ? (int) $request->input('location_id') : null);

        // A tampered, deleted or not offered id gets the same answer (spec 5.4.6, edge 1e).
        if ($location === null || $state->patientType() === null) {
            return redirect()->route('booking.public.location', ['slug' => $slug])
                ->withErrors(['location_id' => __('booking.errors.location_unavailable')]);
        }

        $state->setLocationId((int) $location->id);

        return redirect()->route('booking.public.time', ['slug' => $slug]);
    }

    // ─── Step 3: date and time ───────────────────────────────────────────────

    public function time(Request $request, string $slug): View|RedirectResponse|Response
    {
        $data = $this->timeScreen($request, $slug);

        return is_array($data) ? view('booking.time', $data) : $data;
    }

    /**
     * The times under the calendar for one day, as an HTML fragment. The calendar fetches it when a day
     * is picked, so the page does not reload. A day without times is refused (422), never rendered.
     */
    public function times(Request $request, string $slug): View|RedirectResponse|Response
    {
        $requested = (string) $request->query('date', '');
        $data = $this->timeScreen($request, $slug, fragment: true);

        if (! is_array($data)) {
            return $data;
        }

        if ($data['date'] !== $requested) {
            return response('', 422);
        }

        return view('booking.partials.times', $data);
    }

    /**
     * Everything the date and time step shows: the month calendar (Monday first), the picked day and
     * its times grouped by part of the day.
     *
     * @return array<string, mixed>|View|RedirectResponse|Response
     */
    private function timeScreen(Request $request, string $slug, bool $fragment = false): array|View|RedirectResponse|Response
    {
        [$link, $state] = $this->active($slug);

        if ($this->isResponse($link)) {
            return $link;
        }

        $therapistId = (int) $link->settings->therapist_id;
        $type = $state->patientType();
        $location = $this->pages->offeredLocation($therapistId, $state->locationId());

        if ($type === null) {
            return $fragment ? response('', 409) : redirect()->route('booking.public.landing', ['slug' => $slug]);
        }

        if ($location === null) {
            return $fragment ? response('', 409) : redirect()->route('booking.public.location', ['slug' => $slug]);
        }

        if (! BookingRateLimits::attemptSlots(BookingRateLimits::ipHash($request->ip()))) {
            return response()->view('booking.notice', $this->notice($slug, $link->therapist, $location, 'rate_limited_slots'), 429);
        }

        $horizon = (int) $link->settings->horizon_days;
        $zone = $this->clock->practiceZone($therapistId);
        $today = CarbonImmutable::now($zone)->startOfDay();
        $last = $today->addDays($horizon);
        $available = $this->availability->availableDates($therapistId, (int) $location->id, $type, $today->toDateString(), $last->toDateString());
        $availableSet = array_flip($available);

        // The month on screen: asked for, else the month of the asked day, else the first month. Never
        // before this month or after the month the booking horizon ends in.
        $firstMonth = $today->startOfMonth();
        $lastMonth = $last->startOfMonth();
        $requested = (string) $request->query('date', $state->date() ?? '');
        $monthParam = (string) $request->query('month', '');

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
            $grouped[$slot->partOfDay][] = $slot;
        }

        // The next day with times after the one on screen.
        $after = $date ?? $month->subDay()->endOfMonth()->toDateString();
        $next = collect($available)->first(fn (string $day): bool => $day > $after);
        $nextDate = $next !== null ? ['date' => $next, 'carbon' => CarbonImmutable::parse($next), 'month' => substr($next, 0, 7)] : null;

        return [
            'slug' => $slug,
            'progress' => $this->progress('time', $link->settings, $state, $slug),
            'therapist' => $link->therapist,
            'location' => $location,
            'multipleLocations' => $this->pages->offeredCount($therapistId) > 1,
            'headerMode' => 'chosen',
            'headerLocation' => $location,
            'headerChangeUrl' => $this->pages->offeredCount($therapistId) > 1 ? route('booking.public.location', ['slug' => $slug]) : null,
            'calendar' => $this->calendar($month, $today, $last, $availableSet, $date, $firstMonth, $lastMonth),
            'date' => $date,
            'dateCarbon' => $date !== null ? CarbonImmutable::parse($date) : null,
            'grouped' => $grouped,
            // Back from details lands here with the time still in the session: show it picked (spec 7.2).
            'selectedTime' => $date !== null && $date === $state->date() ? $state->time() : null,
            'nextDate' => $nextDate,
            'duration' => $slots[0]->durationMin ?? ($type === BookingPatientType::Returning ? $link->settings->returning_duration_min : $link->settings->new_duration_min),
            'zoneLabel' => $slots[0]->zoneLabel ?? $this->zoneLabel($therapistId),
            'hasAny' => $available !== [],
            'clinicPhone' => $this->pages->clinicPhoneInternational($link->therapist, $location),
            'notice' => session('booking_notice'),
        ];
    }

    /**
     * One month, Monday first, as weeks of seven days. A day is open only when it has times.
     *
     * @param  array<string, int>  $availableSet
     * @return array{label: string, month: string, prev: ?string, next: ?string, weekdays: list<string>, weeks: list<list<array{date: string, day: int, inMonth: bool, open: bool, today: bool, past: bool, selected: bool, label: string}>>}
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
                'label' => $d->translatedFormat('l j F'),
            ];
        }

        return [
            'label' => $month->translatedFormat('F Y'),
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

    public function chooseSlot(Request $request, string $slug): View|RedirectResponse|Response
    {
        [$link, $state] = $this->active($slug);

        if ($this->isResponse($link)) {
            return $link;
        }

        $therapistId = (int) $link->settings->therapist_id;
        $type = $state->patientType();
        $location = $this->pages->offeredLocation($therapistId, $state->locationId());

        if ($type === null || $location === null) {
            return redirect()->route('booking.public.landing', ['slug' => $slug]);
        }

        $date = (string) $request->input('date');
        $time = (string) $request->input('time');
        $combined = (string) $request->input('slot');

        // The "just taken" screen sends one value, "date|time".
        if (str_contains($combined, '|')) {
            [$date, $time] = explode('|', $combined, 2);
        }

        // The selected slot is not held: check it is still on offer (spec 7.2 steps 1 to 3.1).
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1
            || preg_match('/^\d{2}:\d{2}$/', $time) !== 1
            || ! $this->availability->isSlotAvailable(new SlotQueryData($therapistId, (int) $location->id, $date, $type), $time)) {
            return redirect()->route('booking.public.time', ['slug' => $slug, 'date' => $date])
                ->with('booking_notice', __('booking.errors.slot_gone'));
        }

        $state->setSlot($date, $time);

        return $this->resume($link->settings, $state, $slug);
    }

    // ─── Step 4: details ─────────────────────────────────────────────────────

    public function details(Request $request, string $slug): View|RedirectResponse|Response
    {
        [$link, $state] = $this->active($slug);

        if ($this->isResponse($link)) {
            return $link;
        }

        if ($state->patientType() === null || $state->date() === null || $state->time() === null) {
            return $this->resume($link->settings, $state, $slug);
        }

        $therapistId = (int) $link->settings->therapist_id;
        $location = $this->pages->offeredLocation($therapistId, $state->locationId());
        $returning = $state->patientType() === BookingPatientType::Returning;
        $outcome = session('booking_details');

        return view('booking.details', [
            'slug' => $slug,
            'progress' => $this->progress('details', $link->settings, $state, $slug),
            'therapist' => $link->therapist,
            'headerMode' => 'chosen',
            'headerLocation' => $location,
            'returning' => $returning,
            'countries' => $this->pages->phoneCountries(),
            'phoneNational' => BookingPhoneFormatter::national((string) $state->phone()?->e164),
            'fullName' => $state->fullName(),
            // The neutral answer and the lock (spec 7.2 step 4 items 4 and 5). A locked IP shows it at once.
            'noMatch' => $outcome === Details::NO_MATCH,
            'locked' => $returning && ($outcome === Details::LOCKED || BookingRateLimits::fileMatchIpLocked(BookingRateLimits::ipHash($request->ip()))),
            'otp' => ! $returning && (bool) config('booking.otp_enabled'),
            'clinicPhone' => $this->pages->clinicPhoneInternational($link->therapist, $location),
        ]);
    }

    public function saveDetails(Request $request, string $slug): View|RedirectResponse|Response
    {
        [$link, $state] = $this->active($slug);

        if ($this->isResponse($link)) {
            return $link;
        }

        $type = $state->patientType();

        if ($type === null || $state->date() === null || $state->time() === null) {
            return $this->resume($link->settings, $state, $slug);
        }

        $therapistId = (int) $link->settings->therapist_id;
        $location = $this->pages->offeredLocation($therapistId, $state->locationId());
        $typed = trim((string) $request->input('phone'));

        $result = $this->details->execute(new BookingDetailsData(
            therapistId: $therapistId,
            patientType: $type,
            phone: $this->withCountryCode($typed, (string) $request->input('country', '')),
            fileNumber: $type === BookingPatientType::Returning ? (string) $request->input('file_number') : null,
            fullName: $type === BookingPatientType::New ? (string) $request->input('full_name') : null,
            turnstileToken: (string) $request->input('cf-turnstile-response', ''),
            honeypot: $this->honeypot($request),
            ip: $request->ip(),
        ));

        // The phone is kept for every answer that parsed it, so "Try again" and "Continue as a new
        // patient" do not ask for it twice. The file number is never kept after a miss.
        if ($result->phone !== null) {
            $state->setPhone($result->phone);
        }

        $back = redirect()->route('booking.public.details', ['slug' => $slug]);
        $input = ['phone' => $typed, 'full_name' => (string) $request->input('full_name')];

        switch ($result->status) {
            case Details::MATCHED:
                $state->setFileMatch((int) $result->patientId, (string) $result->fileNumber);

                return $this->resume($link->settings, $state, $slug);

            case Details::ACCEPTED:
            case Details::CODE_SENT:
                $state->setFullName((string) $result->fullName);

                return $this->resume($link->settings, $state, $slug);

            case Details::NO_MATCH:
            case Details::LOCKED:
                $state->clearFileMatch();

                return $back->withInput($input)->with('booking_details', $result->status);

            case Details::INVALID_PHONE:
                return $back->withInput($input)->withErrors(['phone' => $this->phoneError((string) $result->phoneError)]);

            case Details::INVALID_FILE_NUMBER:
                return $back->withInput($input)->withErrors(['file_number' => __('booking.errors.file_number')]);

            case Details::INVALID_NAME:
                return $back->withInput($input)->withErrors(['full_name' => __('booking.errors.name')]);

            case Details::TURNSTILE_FAILED:
                return $back->withInput($input)->withErrors(['turnstile' => __('booking.errors.turnstile')]);

            case Details::RATE_LIMITED:
                return $back->withInput($input)->withErrors(['phone' => __('booking.errors.otp_rate_limited', ['minutes' => max(1, (int) ceil($result->retryAfterSeconds / 60))])]);

            case Details::PENDING_LIMIT:
            case Details::UPCOMING_LIMIT:
                return $this->limitNotice($slug, $link, $location, $result->status);

            case Details::HONEYPOT:
                // A bot sees the normal "request sent" screen. Nothing was looked up or stored.
                $state->rememberResult($state->idempotencyKey(), $this->botPayload($link, $state, $location));

                return redirect()->route('booking.public.done', ['slug' => $slug]);

            case Details::BLOCKED:
                return response()->view('booking.notice', $this->notice($slug, $link->therapist, $location, 'blocked'));

            case Details::CLOSED:
            default:
                return response()->view('booking.notice', $this->notice($slug, $link->therapist, $location, 'closed'));
        }
    }

    /**
     * "Continue as a new patient" after a miss or the lock (spec 7.2 step 4 item 6): the phone stays,
     * the patient adds a name, and the time is checked again for the longer first visit (edge 17).
     */
    public function continueAsNew(Request $request, string $slug): RedirectResponse|View|Response
    {
        [$link, $state] = $this->active($slug);

        if ($this->isResponse($link)) {
            return $link;
        }

        $therapistId = (int) $link->settings->therapist_id;
        $state->continueAsNew();

        $location = $this->pages->offeredLocation($therapistId, $state->locationId());
        $stillFits = $location !== null && $state->date() !== null && $state->time() !== null
            && $this->availability->isSlotAvailable(new SlotQueryData($therapistId, (int) $location->id, (string) $state->date(), BookingPatientType::New), (string) $state->time());

        if (! $stillFits) {
            $state->clearSlot();

            return redirect()->route('booking.public.time', ['slug' => $slug])
                ->with('booking_notice', __('booking.errors.slot_gone_new'));
        }

        return redirect()->route('booking.public.details', ['slug' => $slug]);
    }

    // ─── Step 5: code (only with booking.otp_enabled, new patients) ─────────

    public function code(Request $request, string $slug): View|RedirectResponse|Response
    {
        [$link, $state] = $this->active($slug);

        if ($this->isResponse($link)) {
            return $link;
        }

        if ($this->resumeStep((int) $link->settings->therapist_id, $state) !== 'code') {
            return $this->resume($link->settings, $state, $slug);
        }

        $location = $this->pages->offeredLocation((int) $link->settings->therapist_id, $state->locationId());

        return view('booking.code', [
            'slug' => $slug,
            'progress' => $this->progress('code', $link->settings, $state, $slug),
            'therapist' => $link->therapist,
            'headerMode' => 'chosen',
            'headerLocation' => $location,
            'cooldown' => BookingRateLimits::cooldownSeconds(),
            'clinicPhone' => $this->pages->clinicPhoneInternational($link->therapist, $location),
        ]);
    }

    public function verifyCode(Request $request, string $slug): View|RedirectResponse|Response
    {
        [$link, $state] = $this->active($slug);

        if ($this->isResponse($link)) {
            return $link;
        }

        $therapistId = (int) $link->settings->therapist_id;
        $phone = $state->phone();

        if ($phone === null || $this->resumeStep($therapistId, $state) !== 'code') {
            return $this->resume($link->settings, $state, $slug);
        }

        $back = redirect()->route('booking.public.code', ['slug' => $slug]);
        $result = $this->verifyOtp->execute($therapistId, $phone->e164, (string) $request->input('code'));

        // The code proved the number: now the per phone limits can be told without telling a stranger.
        if ($result->status === Verify::VERIFIED) {
            $limit = $this->limits->reached($therapistId, $phone->phoneHash, (int) $link->settings->max_upcoming_per_phone, direct: false);

            if ($limit !== null) {
                return $this->limitNotice($slug, $link, $this->pages->offeredLocation($therapistId, $state->locationId()), $limit);
            }
        }

        return match ($result->status) {
            Verify::VERIFIED => $this->resume($link->settings, $state, $slug),
            Verify::WRONG_CODE => $back->withErrors(['code' => __('booking.errors.code_wrong', ['left' => $result->attemptsLeft])]),
            Verify::LOCKED => redirect()->route('booking.public.details', ['slug' => $slug])->withErrors(['code' => __('booking.errors.code_locked')]),
            default => redirect()->route('booking.public.details', ['slug' => $slug])->withErrors(['code' => __('booking.errors.code_expired')]),
        };
    }

    // ─── Step 6: review and submit ───────────────────────────────────────────

    public function review(Request $request, string $slug): View|RedirectResponse|Response
    {
        [$link, $state] = $this->active($slug);

        if ($this->isResponse($link)) {
            return $link;
        }

        $therapistId = (int) $link->settings->therapist_id;

        if ($this->resumeStep($therapistId, $state) !== 'review') {
            return $this->resume($link->settings, $state, $slug);
        }

        $location = $this->pages->offeredLocation($therapistId, $state->locationId());
        $type = $state->patientType() ?? BookingPatientType::New;
        $duration = $type === BookingPatientType::Returning ? (int) $link->settings->returning_duration_min : (int) $link->settings->new_duration_min;

        return view('booking.review', [
            'slug' => $slug,
            'progress' => $this->progress('review', $link->settings, $state, $slug),
            'therapist' => $link->therapist,
            'headerMode' => 'chosen',
            'headerLocation' => $location,
            'summary' => [
                'therapist' => BookingTherapistName::for($link->therapist),
                'date' => CarbonImmutable::parse((string) $state->date()),
                'time' => (string) $state->time(),
                'duration' => $duration,
                'zone' => $this->zoneLabel($therapistId),
                'location' => $location,
                'directions' => $location !== null ? $this->pages->directionsUrl($location) : null,
                // A returning patient only ever sees the file's name masked (spec 7.2 step 4 item 3).
                'patient' => $state->patientId() !== null ? $this->matcher->maskedName((int) $state->patientId()) : $state->fullName(),
                'type' => $type->value,
            ],
            // "Change" next to a row goes back to the step that owns it; picking again comes back here.
            'changeLinks' => [
                'when' => route('booking.public.time', ['slug' => $slug, 'date' => $state->date()]),
                'where' => $this->pages->offeredCount($therapistId) > 1 ? route('booking.public.location', ['slug' => $slug]) : null,
                'patient' => route('booking.public.details', ['slug' => $slug]),
            ],
            'cutoffHours' => (int) $link->settings->cancel_cutoff_hours,
            'idempotencyKey' => $state->idempotencyKey(),
        ]);
    }

    public function submit(Request $request, string $slug): View|RedirectResponse|Response
    {
        [$link, $state] = $this->active($slug);

        if ($this->isResponse($link)) {
            return $link;
        }

        $therapistId = (int) $link->settings->therapist_id;

        if ($this->resumeStep($therapistId, $state) !== 'review') {
            return $this->resume($link->settings, $state, $slug);
        }

        $location = $this->pages->offeredLocation($therapistId, $state->locationId());
        $key = $state->idempotencyKey();
        $type = $state->patientType() ?? BookingPatientType::New;

        $result = $this->create->execute(new CreateBookingRequestData(
            therapistId: $therapistId,
            therapistLocationId: (int) $state->locationId(),
            date: (string) $state->date(),
            startTime: (string) $state->time(),
            patientType: $type,
            patientId: null,
            fullName: $type === BookingPatientType::New ? $state->fullName() : null,
            consent: $request->boolean('consent'),
            idempotencyKey: $key,
            turnstileToken: (string) $request->input('cf-turnstile-response', ''),
            honeypot: $this->honeypot($request),
            ip: $request->ip(),
            utm: $state->utm(),
            fileNumber: $type === BookingPatientType::Returning ? $state->fileNumber() : null,
            locale: PublicLocale::normalize(app()->getLocale()),
        ));

        $review = redirect()->route('booking.public.review', ['slug' => $slug]);

        switch ($result->status) {
            case R::CONFIRMED:
            case R::PENDING:
                $state->rememberResult($key, $this->donePayload($result, $link, $state, $location, $result->plainToken));
                $state->resetBooking();

                return redirect()->route('booking.public.done', ['slug' => $slug]);

            case R::HONEYPOT:
            case R::ALREADY_PENDING:
                // A bot, or an unproven phone with a request already waiting: the normal "request sent"
                // screen. Nothing was created and nobody is notified (spec 15.4 item 1, edge 55).
                $state->rememberResult($key, $this->botPayload($link, $state, $location));

                return redirect()->route('booking.public.done', ['slug' => $slug]);

            case R::REPLAYED:
                $earlier = $state->result();

                if (($earlier['key'] ?? null) === $key) {
                    return redirect()->route('booking.public.done', ['slug' => $slug]);
                }

                $state->rememberResult($key, $this->donePayload($result, $link, $state, $location, null));

                return redirect()->route('booking.public.done', ['slug' => $slug]);

            case R::FILE_NOT_FOUND:
                // The same neutral answer as the details step (spec 11.2.4, edge 43).
                $state->clearFileMatch();

                return redirect()->route('booking.public.details', ['slug' => $slug])
                    ->with('booking_details', BookingRateLimits::fileMatchIpLocked(BookingRateLimits::ipHash($request->ip())) ? Details::LOCKED : Details::NO_MATCH);

            case R::SLOT_UNAVAILABLE:
                $state->clearSlot();

                return response()->view('booking.taken', [
                    'slug' => $slug,
                    'therapist' => $link->therapist,
                    'slots' => $result->nextSlots,
                ]);

            case R::NOT_VERIFIED:
                return redirect()->route('booking.public.details', ['slug' => $slug])
                    ->withErrors(['phone' => __('booking.errors.verify_again')]);

            case R::TURNSTILE_FAILED:
                return $review->withErrors(['turnstile' => __('booking.errors.turnstile')]);

            case R::INVALID_INPUT:
                return $this->invalidInput($result, $slug, $state);

            case R::RATE_LIMITED:
                return response()->view('booking.notice', $this->notice($slug, $link->therapist, $location, 'rate_limited', [
                    'minutes' => max(1, (int) ceil($result->retryAfterSeconds / 60)),
                ]), 429);

            case R::PENDING_LIMIT:
            case R::UPCOMING_LIMIT:
                return $this->limitNotice($slug, $link, $location, $result->status);

            case R::LINK_PAUSED:
                return response()->view('booking.notice', $this->notice($slug, $link->therapist, $location, 'link_paused'));

            case R::BLOCKED:
                return response()->view('booking.notice', $this->notice($slug, $link->therapist, $location, 'blocked'));

            case R::CLOSED:
            default:
                return response()->view('booking.notice', $this->notice($slug, $link->therapist, $location, 'closed'));
        }
    }

    private function invalidInput(R $result, string $slug, BookingFlowState $state): RedirectResponse
    {
        $errors = $result->errors;

        // The action words this one in English only.
        if (isset($errors['consent'])) {
            $errors['consent'] = [__('booking.errors.consent')];
        }

        if (isset($errors['full_name']) || isset($errors['file_number']) || isset($errors['patient_id'])) {
            return redirect()->route('booking.public.details', ['slug' => $slug])->withErrors($errors);
        }

        if (isset($errors['date']) || isset($errors['start_time'])) {
            $state->clearSlot();

            return redirect()->route('booking.public.time', ['slug' => $slug]);
        }

        return redirect()->route('booking.public.review', ['slug' => $slug])->withErrors($errors);
    }

    /**
     * @return array<string, mixed>
     */
    private function donePayload(R $result, BookingLinkResolution $link, BookingFlowState $state, mixed $location, ?string $token): array
    {
        $request = $result->request;
        $confirmed = $result->status === R::CONFIRMED
            || ($result->status === R::REPLAYED && $request?->status === BookingRequestStatus::Accepted);

        return [
            'status' => $confirmed ? 'confirmed' : 'pending',
            'date' => $request?->date?->toDateString() ?? (string) $state->date(),
            'time' => substr((string) ($request?->start_time ?? $state->time()), 0, 5),
            'duration' => (int) ($request?->duration_min ?? 0),
            'location_name' => (string) ($location?->name ?? ''),
            'location_address' => (string) ($location?->address ?? ''),
            'directions_url' => $location !== null ? $this->pages->directionsUrl($location) : null,
            'clinic_phone' => $this->pages->clinicPhoneInternational($link->therapist, $location),
            'token' => $token,
        ];
    }

    /**
     * What a bot is shown: the normal "request sent" screen, without a link.
     *
     * @return array<string, mixed>
     */
    private function botPayload(BookingLinkResolution $link, BookingFlowState $state, mixed $location): array
    {
        return [
            'status' => 'pending',
            'date' => (string) ($state->date() ?? CarbonImmutable::now()->toDateString()),
            'time' => (string) ($state->time() ?? ''),
            'duration' => 0,
            'location_name' => (string) ($location?->name ?? ''),
            'location_address' => (string) ($location?->address ?? ''),
            'directions_url' => null,
            'clinic_phone' => $this->pages->clinicPhoneInternational($link->therapist, $location),
            'token' => null,
        ];
    }

    /**
     * The hidden "website" field. Missing is empty. Anything else, including an array, is a bot.
     */
    private function honeypot(Request $request): string
    {
        // ConvertEmptyStringsToNull turns an empty field into null.
        $value = $request->input('website');

        return match (true) {
            $value === null => '',
            is_string($value) => $value,
            default => 'x',
        };
    }

    public function done(Request $request, string $slug): View|RedirectResponse|Response
    {
        [$link, $state] = $this->active($slug);

        if ($this->isResponse($link)) {
            return $link;
        }

        $result = $state->result();

        if ($result === null) {
            return redirect()->route('booking.public.landing', ['slug' => $slug]);
        }

        $token = (string) ($result['token'] ?? '');
        $location = (object) ['name' => (string) ($result['location_name'] ?? ''), 'address' => (string) ($result['location_address'] ?? '')];

        return view('booking.done', [
            'slug' => $slug,
            'therapist' => $link->therapist,
            // The summary below names the location: the header keeps to the therapist.
            'headerMode' => 'none',
            'result' => $result,
            'summary' => [
                'therapist' => BookingTherapistName::for($link->therapist),
                'date' => CarbonImmutable::parse((string) $result['date']),
                'time' => (string) $result['time'],
                'duration' => (int) ($result['duration'] ?? 0),
                // In the page language now, not the language of the submit (the patient may have switched).
                'zone' => $this->zoneLabel((int) $link->settings->therapist_id),
                'location' => $location->name !== '' ? $location : null,
                'directions' => $result['directions_url'] ?? null,
            ],
            'manageUrl' => $token !== '' ? route('booking.manage.show', ['token' => $token]) : null,
            'calendarUrls' => $token !== '' && ($result['status'] ?? '') === 'confirmed' ? [
                'google' => route('booking.manage.calendar', ['token' => $token, 'kind' => 'google']),
                'ics' => route('booking.manage.calendar', ['token' => $token, 'kind' => 'ics']),
            ] : null,
            'clinicPhone' => (string) ($result['clinic_phone'] ?? ''),
        ]);
    }

    // ─── Shared helpers ──────────────────────────────────────────────────────

    /**
     * @return array{0: BookingLinkResolution|View|RedirectResponse|Response, 1: BookingFlowState|null}
     */
    private function active(string $slug): array
    {
        $link = $this->links->execute($slug);

        if ($link->status !== BookingLinkResolution::ACTIVE) {
            return [$this->notActive($link, $slug), null];
        }

        return [$link, BookingFlowState::for((int) $link->settings->therapist_id)];
    }

    private function isResponse(mixed $value): bool
    {
        return $value instanceof View || $value instanceof RedirectResponse || $value instanceof Response;
    }

    private function notActive(BookingLinkResolution $link, string $slug): RedirectResponse|Response
    {
        if ($link->status === BookingLinkResolution::REDIRECT) {
            // Old name based link after it moved to a code (edge 25). The rest of the path is kept.
            $path = substr((string) request()->getPathInfo(), strlen('/book/'.$slug));
            $query = request()->getQueryString();

            return redirect('/book/'.$link->currentSlug.$path.($query !== null ? '?'.$query : ''), 301);
        }

        if ($link->status === BookingLinkResolution::CLOSED) {
            return response()->view('booking.closed', [
                'therapist' => $link->therapist,
                'clinicPhone' => $this->pages->clinicPhoneInternational($link->therapist),
            ]);
        }

        // Reset link and unknown slug: the same page (edge 26).
        return response()->view('booking.inactive', [], 404);
    }

    /**
     * Codes are asked for only from new patients, and only with booking.otp_enabled on (spec 7.4).
     */
    private function needsCode(int $therapistId, BookingFlowState $state): bool
    {
        if (! (bool) config('booking.otp_enabled') || $state->patientType() !== BookingPatientType::New) {
            return false;
        }

        $verified = $this->otps->verifiedPhone($therapistId);

        return $verified === null || $verified->phoneHash !== $state->phone()?->phoneHash;
    }

    /**
     * The first step that still lacks something, or 'review' when everything is there.
     */
    private function resumeStep(int $therapistId, BookingFlowState $state): string
    {
        if ($state->patientType() === null) {
            return 'landing';
        }

        if ($this->pages->offeredLocation($therapistId, $state->locationId()) === null) {
            return 'location';
        }

        if ($state->date() === null || $state->time() === null) {
            return 'time';
        }

        $returning = $state->patientType() === BookingPatientType::Returning;

        if ($state->phone() === null
            || ($returning && ($state->patientId() === null || $state->fileNumber() === null))
            || (! $returning && $state->fullName() === null)) {
            return 'details';
        }

        if ($this->needsCode($therapistId, $state)) {
            return 'code';
        }

        return 'review';
    }

    private function resume(BookingSettings $settings, BookingFlowState $state, string $slug): RedirectResponse
    {
        return redirect()->route('booking.public.'.$this->resumeStep((int) $settings->therapist_id, $state), ['slug' => $slug]);
    }

    /**
     * "Next available: Today, 1:30 PM", in the practice's own zone. With more than one location it
     * also names where.
     *
     * @param  array{date: string, time: string, location: mixed}  $next
     */
    private function nextAvailableText(int $therapistId, array $next, bool $nameLocation): string
    {
        $when = BookingNextAvailable::when($next['date'], $next['time'], $this->today($therapistId));

        return $nameLocation
            ? __('booking.landing.next_available_at', ['when' => $when, 'location' => $next['location']->name])
            : __('booking.landing.next_available', ['when' => $when]);
    }

    private function today(int $therapistId): string
    {
        return CarbonImmutable::now($this->clock->practiceZone($therapistId))->toDateString();
    }

    private function zoneLabel(int $therapistId): string
    {
        return BookingZoneLabel::for($this->clock->practiceZone($therapistId));
    }

    private function phoneError(string $reason): string
    {
        return match ($reason) {
            InvalidBookingPhoneException::COUNTRY_NOT_ALLOWED => __('booking.errors.phone_country'),
            InvalidBookingPhoneException::NOT_MOBILE => __('booking.errors.phone_not_mobile'),
            default => __('booking.errors.phone_invalid'),
        };
    }

    /**
     * @param  array<string, mixed>  $replace
     * @return array<string, mixed>
     */
    /**
     * "You already have a request waiting" or "Booking limit reached", with how many and with whom.
     */
    private function limitNotice(string $slug, BookingLinkResolution $link, mixed $location, string $kind): Response
    {
        return response()->view('booking.notice', $this->notice($slug, $link->therapist, $location, $kind, [
            'count' => (int) $link->settings->max_upcoming_per_phone,
            'therapist' => BookingTherapistName::for($link->therapist),
        ]));
    }

    private function notice(string $slug, User $therapist, mixed $location, string $kind, array $replace = []): array
    {
        return [
            'slug' => $slug,
            'therapist' => $therapist,
            'kind' => $kind,
            'replace' => $replace,
            'clinicPhone' => $this->pages->clinicPhoneInternational($therapist, $location),
        ];
    }

    /**
     * "Step 2 of 4" and the Back link for a step (spec 7.1). The count starts after the landing page.
     * The location step counts only when more than one location is offered, the code step only when
     * a new patient is asked for one.
     *
     * @return array{step: int, total: int, back: string}
     */
    private function progress(string $step, BookingSettings $settings, BookingFlowState $state, string $slug): array
    {
        $multiple = $this->pages->offeredCount((int) $settings->therapist_id) > 1;
        $code = (bool) config('booking.otp_enabled') && $state->patientType() === BookingPatientType::New;

        $steps = [...($multiple ? ['location'] : []), 'time', 'details', ...($code ? ['code'] : []), 'review'];

        $back = match ($step) {
            'location' => 'landing',
            'time' => $multiple ? 'location' : 'landing',
            'details' => 'time',
            'code' => 'details',
            default => $code ? 'code' : 'details',
        };

        return [
            'step' => (int) array_search($step, $steps, true) + 1,
            'total' => count($steps),
            'back' => route('booking.public.'.$back, ['slug' => $slug]),
        ];
    }

    /**
     * The number as typed, with the chosen country's code in front unless the patient typed their own.
     * A leading 0 is the national trunk prefix and goes (03 123 456 becomes +961 3 123 456).
     */
    private function withCountryCode(string $input, string $country): string
    {
        $country = strtoupper($country);
        $dial = collect($this->pages->phoneCountries())->firstWhere('code', $country)['dial'] ?? null;

        if ($dial === null || $input === '' || str_starts_with($input, '+') || str_starts_with($input, '00')) {
            return $input;
        }

        // Read the way that country writes its own numbers (its trunk prefix, if any). The booking phone
        // service validates the result; this only puts the country code in front.
        try {
            $util = PhoneNumberUtil::getInstance();

            return $util->format($util->parse($input, $country), PhoneNumberFormat::E164);
        } catch (NumberParseException) {
            return '+'.$dial.' '.ltrim($input, '0 ');
        }
    }
}
