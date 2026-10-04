<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domains\Booking\Actions\CreateBookingRequestAction;
use App\Domains\Booking\Actions\ResolveBookingLinkAction;
use App\Domains\Booking\Actions\SendBookingOtpAction;
use App\Domains\Booking\Actions\VerifyBookingOtpAction;
use App\Domains\Booking\DTO\BookingLinkResolution;
use App\Domains\Booking\DTO\CreateBookingRequestData;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\DTO\SendBookingOtpData;
use App\Domains\Booking\DTO\SendBookingOtpResult as Otp;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\DTO\VerifyBookingOtpResult as Verify;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Interface\IBookingSettingsRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Interface\Services\IReturningPatientMatcher;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Services\BookingOtpService;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Booking\Support\BookingFlowState;
use App\Domains\Booking\Support\BookingIntake;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Booking\Support\BookingTherapistName;
use App\Domains\Booking\Support\VerifiedPhone;
use App\Domains\Users\Models\User;
use App\Support\Localization\PublicLocale;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * The public booking pages (spec 7.1). Thin: every rule lives in an Action or Service. This class
 * resolves the slug, keeps the picks in BookingFlowState, and maps results to screens.
 *
 * Submit outcomes and the screen (and next step) each one gets:
 *
 *   CONFIRMED         done, "Your appointment is confirmed", manage link, details come on WhatsApp
 *   PENDING           done, "Request sent, waiting for approval", manage link
 *   HONEYPOT          the same screen as PENDING, without a link, nothing was created
 *   REPLAYED          the screen of the first submit (kept in the session), or a link free version
 *   SLOT_UNAVAILABLE  "This time was just taken" with the next three times as buttons
 *   CLOSED            "not accepting online bookings" with the clinic phone
 *   BLOCKED           one generic message with the clinic phone, no reason
 *   NOT_VERIFIED      back to the phone step
 *   PENDING_LIMIT     "you already have a request waiting", clinic phone
 *   UPCOMING_LIMIT    "you have the maximum number of upcoming bookings", clinic phone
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
        private readonly SendBookingOtpAction $sendOtp,
        private readonly VerifyBookingOtpAction $verifyOtp,
        private readonly BookingOtpService $otps,
        private readonly BookingPhoneService $phones,
        private readonly IReturningPatientMatcher $matcher,
        private readonly CreateBookingRequestAction $create,
    ) {}

    // ─── Step 1: landing ─────────────────────────────────────────────────────

    public function landing(Request $request, string $slug): View|RedirectResponse|Response
    {
        $link = $this->links->execute($slug);

        if ($link->status !== BookingLinkResolution::ACTIVE) {
            return $this->notActive($link, $slug);
        }

        $state = BookingFlowState::for((int) $link->settings->therapist_id);
        $state->captureUtm($request->query());

        $therapistId = (int) $link->settings->therapist_id;
        $locations = $this->pages->offeredLocations($therapistId, BookingPatientType::New);

        return view('booking.landing', [
            'slug' => $slug,
            'therapist' => $link->therapist,
            'locations' => $locations,
            'clinicPhone' => $this->pages->clinicPhoneInternational($link->therapist),
            'chosen' => $state->patientType(),
        ]);
    }

    public function chooseType(Request $request, string $slug): View|RedirectResponse|Response
    {
        [$link, $state] = $this->active($slug);

        if ($link instanceof Response || $link instanceof View || $link instanceof RedirectResponse) {
            return $link;
        }

        $type = BookingPatientType::tryFrom((string) $request->input('patient_type'));

        if ($type === null) {
            return redirect()->route('booking.public.landing', ['slug' => $slug])
                ->withErrors(['patient_type' => __('booking.errors.pick_type')]);
        }

        if ($state->patientType() !== $type) {
            // Another session length: the picked time may no longer be valid.
            $state->clearSlot();
            $state->setIdentity(null, null);
        }

        $state->setPatientType($type);

        return $this->afterType($link->settings, $state, $slug);
    }

    private function afterType(BookingSettings $settings, BookingFlowState $state, string $slug): RedirectResponse
    {
        $therapistId = (int) $settings->therapist_id;
        $locations = $this->pages->offeredLocations($therapistId, $state->patientType() ?? BookingPatientType::New);

        if ($locations === []) {
            return redirect()->route('booking.public.landing', ['slug' => $slug]);
        }

        if (count($locations) === 1) {
            // Spec 7.1 step 2: skipped and auto selected when there is one.
            $state->setLocationId((int) $locations[0]['location']->id);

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

        $rows = $this->pages->offeredLocations((int) $link->settings->therapist_id, $state->patientType());

        return view('booking.location', [
            'slug' => $slug,
            'progress' => $this->progress('location', $link->settings, $slug),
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
        $zone = app(\App\Domains\Appointments\Interface\Services\IAppointmentClock::class)->practiceZone($therapistId);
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
            'progress' => $this->progress('time', $link->settings, $slug),
            'therapist' => $link->therapist,
            'location' => $location,
            'multipleLocations' => $this->pages->offeredCount($therapistId) > 1,
            'calendar' => $this->calendar($month, $today, $last, $availableSet, $date, $firstMonth, $lastMonth),
            'date' => $date,
            'dateCarbon' => $date !== null ? CarbonImmutable::parse($date) : null,
            'grouped' => $grouped,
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
     * @return array{label: string, month: string, prev: ?string, next: ?string, weekdays: list<string>, weeks: list<list<array{date: string, day: int, inMonth: bool, open: bool, today: bool, selected: bool, label: string}>>}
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
                'selected' => $key === $date,
                'label' => $d->translatedFormat('l j F'),
            ];
        }

        return [
            'label' => $month->translatedFormat('F Y'),
            'month' => $month->format('Y-m'),
            'prev' => $month->gt($firstMonth) ? $month->subMonth()->format('Y-m') : null,
            'next' => $month->lt($lastMonth) ? $month->addMonth()->format('Y-m') : null,
            'weekdays' => array_map(fn (int $i): string => $start->addDays($i)->isoFormat('dd'), range(0, 6)),
            'weeks' => array_chunk($days, 7),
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

        // The selected slot is not held yet: check it is still on offer (spec 7.2 steps 1 to 3.1).
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1
            || preg_match('/^\d{2}:\d{2}$/', $time) !== 1
            || ! $this->availability->isSlotAvailable(new SlotQueryData($therapistId, (int) $location->id, $date, $type), $time)) {
            return redirect()->route('booking.public.time', ['slug' => $slug, 'date' => $date])
                ->with('booking_notice', __('booking.errors.slot_gone'));
        }

        $state->setSlot($date, $time);

        return $this->resume($link->settings, $state, $slug);
    }

    // ─── Step 4: phone and code ──────────────────────────────────────────────

    public function phone(Request $request, string $slug): View|RedirectResponse|Response
    {
        [$link, $state] = $this->active($slug);

        if ($this->isResponse($link)) {
            return $link;
        }

        if ($state->date() === null || $state->time() === null) {
            return redirect()->route('booking.public.time', ['slug' => $slug]);
        }

        $therapistId = (int) $link->settings->therapist_id;

        if ($this->otps->isVerified($therapistId) !== null) {
            return redirect()->route('booking.public.identity', ['slug' => $slug]);
        }

        $location = $this->pages->offeredLocation($therapistId, $state->locationId());

        $countries = $this->pages->phoneCountries();

        return view('booking.phone', [
            'slug' => $slug,
            'progress' => $this->progress('phone', $link->settings, $slug),
            'therapist' => $link->therapist,
            'codeSent' => $state->phoneInput() !== null,
            'countries' => $countries,
            'phoneNational' => $this->nationalPart(session('booking_phone_retry'), $countries),
            'cooldown' => BookingRateLimits::cooldownSeconds(),
            'clinicPhone' => $this->pages->clinicPhoneInternational($link->therapist, $location),
        ]);
    }

    public function sendCode(Request $request, string $slug): View|RedirectResponse|Response
    {
        [$link, $state] = $this->active($slug);

        if ($this->isResponse($link)) {
            return $link;
        }

        $therapistId = (int) $link->settings->therapist_id;
        $location = $this->pages->offeredLocation($therapistId, $state->locationId());
        $typed = trim((string) $request->input('phone'));
        $phoneInput = $this->withCountryCode($typed, (string) $request->input('country', ''));

        $result = $this->sendOtp->execute(new SendBookingOtpData(
            $therapistId,
            $phoneInput,
            (string) $request->input('cf-turnstile-response', ''),
            $this->honeypot($request),
            $request->ip(),
        ));

        $back = redirect()->route('booking.public.phone', ['slug' => $slug]);

        return match ($result->status) {
            Otp::SENT => $this->codeSent($state, $phoneInput, $back, $request),
            Otp::INVALID_PHONE => $back->withInput(['phone' => $typed])->withErrors(['phone' => $this->phoneError((string) $result->phoneError)]),
            Otp::TURNSTILE_FAILED => $back->withInput(['phone' => $typed])->withErrors(['turnstile' => __('booking.errors.turnstile')]),
            Otp::RATE_LIMITED => $back->withInput(['phone' => $typed])->withErrors(['phone' => __('booking.errors.otp_rate_limited', ['minutes' => max(1, (int) ceil($result->retryAfterSeconds / 60))])]),
            Otp::BLOCKED => response()->view('booking.notice', $this->notice($slug, $link->therapist, $location, 'blocked'), 200),
            default => response()->view('booking.notice', $this->notice($slug, $link->therapist, $location, 'closed'), 200),
        };
    }

    private function codeSent(BookingFlowState $state, string $phoneInput, RedirectResponse $back, Request $request): RedirectResponse
    {
        // The honeypot case also answers "sent". Only a real send stores the number.
        if (trim($this->honeypot($request)) !== '') {
            return $back->with('booking_status', 'code_sent');
        }

        $state->setPhoneInput($phoneInput);

        return $back->with('booking_status', 'code_sent');
    }

    public function verifyCode(Request $request, string $slug): View|RedirectResponse|Response
    {
        [$link, $state] = $this->active($slug);

        if ($this->isResponse($link)) {
            return $link;
        }

        $therapistId = (int) $link->settings->therapist_id;
        $phone = $state->phoneInput();
        $back = redirect()->route('booking.public.phone', ['slug' => $slug]);

        if ($phone === null) {
            return $back;
        }

        $result = $this->verifyOtp->execute($therapistId, $phone, (string) $request->input('code'));

        return match ($result->status) {
            Verify::VERIFIED => redirect()->route('booking.public.identity', ['slug' => $slug]),
            Verify::WRONG_CODE => $back->withErrors(['code' => __('booking.errors.code_wrong', ['left' => $result->attemptsLeft])]),
            Verify::LOCKED => $this->dropPhone($state, $back)->withErrors(['code' => __('booking.errors.code_locked')]),
            default => $this->dropPhone($state, $back)->withErrors(['code' => __('booking.errors.code_expired')]),
        };
    }

    public function changePhone(Request $request, string $slug): RedirectResponse
    {
        [$link, $state] = $this->active($slug);

        if ($this->isResponse($link)) {
            return $link;
        }

        $previous = $state->phoneInput();
        $state->setPhoneInput(null);

        // "Send a new code" and "Use a different number" land on the number field with the last number filled in.
        return redirect()->route('booking.public.phone', ['slug' => $slug])->with('booking_phone_retry', $previous);
    }

    private function dropPhone(BookingFlowState $state, RedirectResponse $back): RedirectResponse
    {
        $state->setPhoneInput(null);

        return $back;
    }

    // ─── Step 5: identity ────────────────────────────────────────────────────

    public function identity(Request $request, string $slug): View|RedirectResponse|Response
    {
        [$link, $state] = $this->active($slug);

        if ($this->isResponse($link)) {
            return $link;
        }

        $therapistId = (int) $link->settings->therapist_id;
        $verified = $this->verified($therapistId);

        if ($verified === null) {
            return redirect()->route('booking.public.phone', ['slug' => $slug]);
        }

        $type = $state->patientType();

        // Masked names appear only here, after the code was verified (spec 15.4.2).
        $candidates = $type === BookingPatientType::Returning
            ? $this->matcher->candidatesFor($therapistId, $this->phones->parse($verified->e164)->comparable)
            : [];

        return view('booking.identity', [
            'slug' => $slug,
            'progress' => $this->progress('identity', $link->settings, $slug),
            'therapist' => $link->therapist,
            'type' => $type,
            'candidates' => $candidates,
            'selectedPatientId' => $state->patientId(),
            'fullName' => old('full_name', $state->fullName()),
        ]);
    }

    public function saveIdentity(Request $request, string $slug): View|RedirectResponse|Response
    {
        [$link, $state] = $this->active($slug);

        if ($this->isResponse($link)) {
            return $link;
        }

        $therapistId = (int) $link->settings->therapist_id;
        $verified = $this->verified($therapistId);

        if ($verified === null || $state->patientType() === null) {
            return redirect()->route('booking.public.phone', ['slug' => $slug]);
        }

        $back = redirect()->route('booking.public.identity', ['slug' => $slug]);
        $choice = (string) $request->input('choice', 'new');

        if ($state->patientType() === BookingPatientType::Returning && str_starts_with($choice, 'patient:')) {
            $patientId = (int) substr($choice, 8);
            $comparable = $this->phones->parse($verified->e164)->comparable;

            if (! $this->matcher->isCandidate($therapistId, $comparable, $patientId)) {
                return $back->withErrors(['choice' => __('booking.errors.pick_file')]);
            }

            $state->setIdentity($patientId, null);

            return $this->resume($link->settings, $state, $slug);
        }

        $name = trim((string) preg_replace('/\s+/u', ' ', (string) $request->input('full_name')));

        if (mb_strlen($name) < 2 || mb_strlen($name) > 100 || preg_match('/^[\p{L}\p{M}][\p{L}\p{M} \'.\-]*$/u', $name) !== 1) {
            return $back->withInput(['full_name' => $name])->withErrors(['full_name' => __('booking.errors.name')]);
        }

        if ($state->patientType() === BookingPatientType::Returning) {
            // "Someone new", or no file found: becomes a new patient booking (spec 7.2 step 5.3, edge 17).
            $state->setPatientType(BookingPatientType::New);

            $location = $this->pages->offeredLocation($therapistId, $state->locationId());
            $stillFits = $location !== null && $state->date() !== null && $state->time() !== null
                && $this->availability->isSlotAvailable(new SlotQueryData($therapistId, (int) $location->id, $state->date(), BookingPatientType::New), $state->time());

            $state->setIdentity(null, $name);

            if (! $stillFits) {
                $state->clearSlot();

                return redirect()->route('booking.public.time', ['slug' => $slug])
                    ->with('booking_notice', __('booking.errors.slot_gone_new'));
            }

            return $this->resume($link->settings, $state, $slug);
        }

        $state->setIdentity(null, $name);

        return $this->resume($link->settings, $state, $slug);
    }

    // ─── Step 6: intake (optional) ───────────────────────────────────────────

    public function intake(Request $request, string $slug): View|RedirectResponse|Response
    {
        [$link, $state] = $this->active($slug);

        if ($this->isResponse($link)) {
            return $link;
        }

        $therapistId = (int) $link->settings->therapist_id;

        if ($this->resumeStepBefore($therapistId, $state) !== null) {
            return redirect()->route('booking.public.'.$this->resumeStepBefore($therapistId, $state), ['slug' => $slug]);
        }

        if (! (bool) $link->settings->intake_enabled) {
            return redirect()->route('booking.public.review', ['slug' => $slug]);
        }

        return view('booking.intake', [
            'slug' => $slug,
            'progress' => $this->progress('intake', $link->settings, $slug),
            'therapist' => $link->therapist,
            'returning' => $state->patientType() === BookingPatientType::Returning,
            'areas' => BookingIntake::AREAS,
            'maxText' => BookingIntake::TEXT_MAX_LENGTH,
            'values' => old() !== [] ? old() : ($state->intake() ?? []),
        ]);
    }

    public function saveIntake(Request $request, string $slug): View|RedirectResponse|Response
    {
        [$link, $state] = $this->active($slug);

        if ($this->isResponse($link)) {
            return $link;
        }

        $therapistId = (int) $link->settings->therapist_id;

        if ($this->resumeStepBefore($therapistId, $state) !== null) {
            return redirect()->route('booking.public.'.$this->resumeStepBefore($therapistId, $state), ['slug' => $slug]);
        }

        // "Skip for now" is always there (spec 7.2 step 6). Both buttons end the step.
        if ($request->has('skip') || ! (bool) $link->settings->intake_enabled) {
            $state->setIntake(null);

            return redirect()->route('booking.public.review', ['slug' => $slug]);
        }

        $raw = $request->only(['main_complaint', 'pain_areas', 'pain_level', 'progression', 'medical_history', 'allergies', 'medications']);
        $state->setIntake(BookingIntake::sanitize($raw, $state->patientType() === BookingPatientType::Returning));

        return redirect()->route('booking.public.review', ['slug' => $slug]);
    }

    // ─── Step 7: review and submit ───────────────────────────────────────────

    public function review(Request $request, string $slug): View|RedirectResponse|Response
    {
        [$link, $state] = $this->active($slug);

        if ($this->isResponse($link)) {
            return $link;
        }

        $therapistId = (int) $link->settings->therapist_id;
        $resume = $this->resumeStep($therapistId, $state);

        if ($resume !== 'review') {
            return redirect()->route('booking.public.'.$resume, ['slug' => $slug]);
        }

        $verified = $this->verified($therapistId);
        $location = $this->pages->offeredLocation($therapistId, $state->locationId());
        $type = $state->patientType() ?? BookingPatientType::New;
        $duration = $type === BookingPatientType::Returning ? (int) $link->settings->returning_duration_min : (int) $link->settings->new_duration_min;
        $candidate = null;

        if ($state->patientId() !== null && $verified !== null) {
            foreach ($this->matcher->candidatesFor($therapistId, $this->phones->parse($verified->e164)->comparable) as $c) {
                if ($c->patientId === $state->patientId()) {
                    $candidate = $c->maskedName;
                }
            }
        }

        return view('booking.review', [
            'slug' => $slug,
            'progress' => $this->progress('review', $link->settings, $slug),
            'therapist' => $link->therapist,
            'summary' => [
                'therapist' => BookingTherapistName::for($link->therapist),
                'date' => CarbonImmutable::parse((string) $state->date()),
                'time' => (string) $state->time(),
                'duration' => $duration,
                'zone' => $this->zoneLabel($therapistId),
                'location' => $location,
                'directions' => $location !== null ? $this->pages->directionsUrl($location) : null,
                'patient' => $candidate ?? $state->fullName(),
                'type' => $type->value,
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
        $resume = $this->resumeStep($therapistId, $state);

        if ($resume !== 'review') {
            return redirect()->route('booking.public.'.$resume, ['slug' => $slug]);
        }

        $location = $this->pages->offeredLocation($therapistId, $state->locationId());
        $key = $state->idempotencyKey();

        $result = $this->create->execute(new CreateBookingRequestData(
            therapistId: $therapistId,
            therapistLocationId: (int) $state->locationId(),
            date: (string) $state->date(),
            startTime: (string) $state->time(),
            patientType: $state->patientType() ?? BookingPatientType::New,
            patientId: $state->patientId(),
            fullName: $state->fullName(),
            consent: $request->boolean('consent'),
            idempotencyKey: $key,
            turnstileToken: (string) $request->input('cf-turnstile-response', ''),
            honeypot: $this->honeypot($request),
            ip: $request->ip(),
            utm: $state->utm(),
            intake: $state->intake(),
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
                // A bot sees the normal "request sent" screen. Nothing was created.
                $state->rememberResult($key, $this->donePayload($result, $link, $state, $location, null) + ['status' => 'pending']);

                return redirect()->route('booking.public.done', ['slug' => $slug]);

            case R::REPLAYED:
                $earlier = $state->result();

                if (($earlier['key'] ?? null) === $key) {
                    return redirect()->route('booking.public.done', ['slug' => $slug]);
                }

                $state->rememberResult($key, $this->donePayload($result, $link, $state, $location, null));

                return redirect()->route('booking.public.done', ['slug' => $slug]);

            case R::SLOT_UNAVAILABLE:
                $state->clearSlot();

                return response()->view('booking.taken', [
                    'slug' => $slug,
                    'therapist' => $link->therapist,
                    'slots' => $result->nextSlots,
                ]);

            case R::NOT_VERIFIED:
                return redirect()->route('booking.public.phone', ['slug' => $slug])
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
                return response()->view('booking.notice', $this->notice($slug, $link->therapist, $location, 'pending_limit'));

            case R::UPCOMING_LIMIT:
                return response()->view('booking.notice', $this->notice($slug, $link->therapist, $location, 'upcoming_limit'));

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

        if (isset($errors['full_name']) || isset($errors['patient_id'])) {
            return redirect()->route('booking.public.identity', ['slug' => $slug])->withErrors($errors);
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
        $therapistId = (int) $link->settings->therapist_id;
        $confirmed = $result->status === R::CONFIRMED
            || ($result->status === R::REPLAYED && $request?->status === \App\Domains\Booking\Enums\BookingRequestStatus::Accepted);
        $date = $request?->date?->toDateString() ?? (string) $state->date();
        $time = substr((string) ($request?->start_time ?? $state->time()), 0, 5);

        return [
            'status' => $confirmed ? 'confirmed' : 'pending',
            'date' => $date,
            'time' => $time,
            'duration' => (int) ($request?->duration_min ?? 0),
            'location_name' => (string) ($location?->name ?? ''),
            'location_address' => (string) ($location?->address ?? ''),
            'directions_url' => $location !== null ? $this->pages->directionsUrl($location) : null,
            'clinic_phone' => $this->pages->clinicPhoneInternational($link->therapist, $location),
            'zone_label' => $this->zoneLabel($therapistId),
            'token' => $token,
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

        return view('booking.done', [
            'slug' => $slug,
            'therapist' => $link->therapist,
            'result' => $result,
            'summary' => [
                'therapist' => BookingTherapistName::for($link->therapist),
                'date' => CarbonImmutable::parse((string) $result['date']),
                'time' => (string) $result['time'],
                'duration' => (int) ($result['duration'] ?? 0),
                'zone' => (string) ($result['zone_label'] ?? ''),
                'location' => ($result['location_name'] ?? '') !== '' ? (object) ['name' => $result['location_name'], 'address' => $result['location_address'] ?? ''] : null,
                'directions' => $result['directions_url'] ?? null,
            ],
            'manageUrl' => ! empty($result['token']) ? url('/booking/'.$result['token']) : null,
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
            // Old slug after a slug change keeps working (edge 25). The rest of the path is kept.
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

    private function verified(int $therapistId): ?VerifiedPhone
    {
        return $this->otps->isVerified($therapistId);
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

        if ($this->verified($therapistId) === null) {
            return 'phone';
        }

        if ($state->patientId() === null && $state->fullName() === null) {
            return 'identity';
        }

        // Step 6, only when the therapist collects intake and the patient has not answered or skipped yet.
        if (! $state->intakeDone() && (bool) app(IBookingSettingsRepository::class)->findForTherapist($therapistId)?->intake_enabled) {
            return 'intake';
        }

        return 'review';
    }

    /**
     * The step that must come before intake, or null when intake may be shown: slot, phone and identity are done.
     */
    private function resumeStepBefore(int $therapistId, BookingFlowState $state): ?string
    {
        $step = $this->resumeStep($therapistId, $state);

        return in_array($step, ['intake', 'review'], true) ? null : $step;
    }

    private function resume(BookingSettings $settings, BookingFlowState $state, string $slug): RedirectResponse
    {
        return redirect()->route('booking.public.'.$this->resumeStep((int) $settings->therapist_id, $state), ['slug' => $slug]);
    }

    private function zoneLabel(int $therapistId): string
    {
        $zone = app(\App\Domains\Appointments\Interface\Services\IAppointmentClock::class)->practiceZone($therapistId);
        $name = last(explode('/', $zone));

        return str_replace('_', ' ', $name).' time';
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
     * "Step 2 of 6" and the Back link for a step. The location step only counts when more than one
     * location is offered; the intake step only when the therapist collects it.
     *
     * @return array{step: int, total: int, back: string}
     */
    private function progress(string $step, BookingSettings $settings, string $slug): array
    {
        $multiple = $this->pages->offeredCount((int) $settings->therapist_id) > 1;
        $intake = (bool) $settings->intake_enabled;

        $steps = ['type', ...($multiple ? ['location'] : []), 'time', 'phone', 'identity', ...($intake ? ['intake'] : []), 'review'];

        $back = match ($step) {
            'location' => 'landing',
            'time' => $multiple ? 'location' : 'landing',
            'phone', 'identity' => 'time',
            'intake' => 'identity',
            default => $intake ? 'intake' : 'identity',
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
        $dial = collect($this->pages->phoneCountries())->firstWhere('code', strtoupper($country))['dial'] ?? null;

        if ($dial === null || $input === '' || str_starts_with($input, '+') || str_starts_with($input, '00')) {
            return $input;
        }

        return '+'.$dial.' '.ltrim($input, '0 ');
    }

    /**
     * What goes back into the number field: the stored number without its country code.
     *
     * @param  list<array{code: string, dial: string, name: string}>  $countries
     */
    private function nationalPart(mixed $stored, array $countries): string
    {
        $number = trim((string) $stored);

        foreach ($countries as $country) {
            if (str_starts_with($number, '+'.$country['dial'])) {
                return ltrim(substr($number, strlen($country['dial']) + 1));
            }
        }

        return $number;
    }
}
