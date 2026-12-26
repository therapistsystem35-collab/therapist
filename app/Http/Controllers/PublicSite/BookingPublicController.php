<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Actions\CreateBookingRequestAction;
use App\Domains\Booking\Actions\SubmitBookingDetailsAction;
use App\Domains\Booking\Actions\VerifyBookingOtpAction;
use App\Domains\Booking\DTO\BookingDetailsData;
use App\Domains\Booking\DTO\BookingDetailsResult as Details;
use App\Domains\Booking\DTO\BookingFlowContext;
use App\Domains\Booking\DTO\CreateBookingRequestData;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\DTO\SlotData;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\DTO\VerifyBookingOtpResult as Verify;
use App\Domains\Booking\Enums\BookingForWhom;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingScreen;
use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Presentation\Screens\CodeScreen;
use App\Domains\Booking\Presentation\Screens\DetailsScreen;
use App\Domains\Booking\Presentation\Screens\DoneScreen;
use App\Domains\Booking\Presentation\Screens\LandingScreen;
use App\Domains\Booking\Presentation\Screens\LocationScreen;
use App\Domains\Booking\Presentation\Screens\NoticeScreen;
use App\Domains\Booking\Presentation\Screens\PatientScreen;
use App\Domains\Booking\Presentation\Screens\ReviewScreen;
use App\Domains\Booking\Presentation\Screens\TakenScreen;
use App\Domains\Booking\Presentation\Screens\TimeScreen;
use App\Domains\Booking\Services\BookingDoneScreenService;
use App\Domains\Booking\Services\BookingFlowSteps;
use App\Domains\Booking\Services\BookingOpenState;
use App\Domains\Booking\Services\BookingPhoneLimits;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Booking\Services\BookingVisitCounter;
use App\Domains\Booking\Services\BookingVisitorIdentity;
use App\Domains\Booking\Services\ReturningPatientMatcher;
use App\Domains\Booking\Support\AvailabilityDiagnostics;
use App\Domains\Booking\Support\BookingPatientName;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Booking\Support\BookingTherapistName;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Http\Responses\BookingPageResponse;
use App\Support\Localization\PublicLocale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;
use Throwable;

/**
 * The public booking pages (spec 7.1). Thin: every rule lives in an Action or Service, and every screen's
 * props in its presenter (Domains/Booking/Presentation/Screens). BookingFlowResolver resolves the link once
 * per request (a link that is not active never reaches a step); this class keeps the picks in
 * BookingFlowState and maps results to screens.
 *
 * Steps: landing, location (more than one offered), date and time, details (returning: phone and
 * file number; new: name and phone), code (every public patient, with booking.otp_enabled), review, done.
 *
 * Submit outcomes and the screen each one gets:
 *
 *   CONFIRMED         done, "Your appointment is confirmed", manage link
 *   PENDING           done, "Request sent. The clinic will contact you to confirm.", manage link
 *   HONEYPOT          the screen of a PENDING request, with a decoy link (BookingDoneScreenService);
 *                     nothing was created
 *   ALREADY_PENDING   the same as HONEYPOT: an unproven new patient phone with a request waiting (edge 55)
 *   DAILY_LIMIT_DISGUISED  the same as HONEYPOT: an unproven new patient phone at the created per phone limit
 *   REPLAYED          the screen of the first submit (kept in the session), or the same screen rebuilt
 *                     with the same manage link (derived again from the request)
 *   FILE_NOT_FOUND    back to details with the neutral no match message (counts as a failed match)
 *   SLOT_UNAVAILABLE  "This time was just taken" with the nearest free times as buttons (that day either
 *                     side first, then the next days), the session length and the zone
 *   PATIENT_BUSY      back to the time step: the patient already has an appointment then
 *   CLOSED            "not accepting online bookings" with the clinic phone
 *   BLOCKED           one generic message with the clinic phone, no reason
 *   NOT_VERIFIED      back to the details step
 *   PENDING_LIMIT     "you already have a request waiting", clinic phone (proven phones only)
 *   UPCOMING_LIMIT    "you have the maximum number of upcoming bookings", clinic phone (proven phones
 *                     only; an unproven new patient phone gets BLOCKED instead, spec 15.4 item 1)
 *   LINK_PAUSED       "not accepting new requests right now", clinic phone (new patients only; the landing
 *                     page already says so on the new patient choice)
 *   RATE_LIMITED      "too many attempts", wait time, clinic phone (per IP, or a proven phone's own count)
 *   TURNSTILE_FAILED  back to review with a retry message
 *   INVALID_INPUT     back to the step that owns the field
 */
final class BookingPublicController
{
    public function __construct(
        private readonly BookingFlowResolver $flows,
        private readonly BookingFlowSteps $steps,
        private readonly BookingPublicPageService $pages,
        private readonly IAvailabilityService $availability,
        private readonly SubmitBookingDetailsAction $details,
        private readonly VerifyBookingOtpAction $verifyOtp,
        private readonly CreateBookingRequestAction $create,
        private readonly BookingVisitCounter $visits,
        private readonly BookingVisitorIdentity $visitorIdentity,
        private readonly BookingOpenState $openState,
        private readonly BookingDoneScreenService $doneScreens,
        private readonly NoticeScreen $notices,
        private readonly TakenScreen $taken,
        private readonly ReturningPatientMatcher $matcher,
        private readonly BookingPhoneService $phones,
        private readonly BookingPhoneLimits $limits,
    ) {}

    // ─── Step 1: landing ─────────────────────────────────────────────────────

    public function landing(Request $request, string $slug, LandingScreen $screen): Response|JsonResponse
    {
        $flow = $this->flows->resolve($request, $slug);

        // Runs the availability engine for every offered location: the slot listing limit applies.
        if (! $this->slotsAllowed($request)) {
            return $this->slotsLimited($flow, null);
        }

        // One person once per practice month, by hashes only. Never breaks the page: a failed count is reported.
        try {
            $this->visits->record($request, $flow->therapistId);
        } catch (Throwable $e) {
            report($e);
        }

        return $this->page(BookingScreen::Landing, $screen->present($flow));
    }

    public function chooseType(Request $request, string $slug): RedirectResponse
    {
        $flow = $this->flows->resolve($request, $slug);
        $type = BookingPatientType::tryFrom((string) $request->input('patient_type'));

        if ($type === null) {
            return $this->to('landing', $flow)->withErrors(['patient_type' => __('booking.errors.pick_type')]);
        }

        // A paused link takes no new patient request; the landing page says so on that choice.
        if ($type === BookingPatientType::New && $this->openState->newPatientsPaused($flow->therapistId)) {
            return $this->to('landing', $flow);
        }

        // Another type is another session length and another details step.
        $flow->state->setPatientType($type);

        $locations = $this->pages->offeredLocationsList($flow->therapistId);

        if ($locations === []) {
            return $this->to('landing', $flow);
        }

        if (count($locations) === 1) {
            // Spec 7.1 step 2: skipped and auto selected when there is one.
            $flow->state->setLocationId((int) $locations[0]->id);

            return $this->to('time', $flow);
        }

        return $this->to('location', $flow);
    }

    // ─── Step 2: location ────────────────────────────────────────────────────

    public function location(Request $request, string $slug, LocationScreen $screen): RedirectResponse|Response|JsonResponse
    {
        $flow = $this->flows->resolve($request, $slug);
        $type = $flow->state->patientType();

        if ($type === null) {
            return $this->to('landing', $flow);
        }

        // The next free time per location runs the availability engine: the slot listing limit applies.
        if (! $this->slotsAllowed($request)) {
            return $this->slotsLimited($flow, null);
        }

        return $this->page(BookingScreen::Location, $screen->present($flow, $type));
    }

    public function chooseLocation(Request $request, string $slug): RedirectResponse
    {
        $flow = $this->flows->resolve($request, $slug);
        $location = $this->pages->offeredLocation($flow->therapistId, is_numeric($request->input('location_id')) ? (int) $request->input('location_id') : null);

        // A tampered, deleted or not offered id gets the same answer (spec 5.4.6, edge 1e).
        if ($location === null || $flow->state->patientType() === null) {
            return $this->to('location', $flow)->withErrors(['location_id' => __('booking.errors.location_unavailable')]);
        }

        $flow->state->setLocationId((int) $location->id);

        return $this->to('time', $flow);
    }

    // ─── Step 3: date and time ───────────────────────────────────────────────

    public function time(Request $request, string $slug, TimeScreen $screen): RedirectResponse|Response|JsonResponse
    {
        $flow = $this->flows->resolve($request, $slug);
        $props = $this->timeProps($request, $flow, $screen, fragment: false);

        return is_array($props) ? $this->page(BookingScreen::Time, $props) : $props;
    }

    /**
     * The times under the calendar for one day. The calendar fetches them when a day is picked, so the
     * page does not reload. A day without times is refused (422), never rendered.
     */
    public function times(Request $request, string $slug, TimeScreen $screen): RedirectResponse|Response|JsonResponse
    {
        $flow = $this->flows->resolve($request, $slug);
        $props = $this->timeProps($request, $flow, $screen, fragment: true);

        if (! is_array($props)) {
            return $props;
        }

        if ($props['date'] !== (string) $request->query('date', '')) {
            return response('', 422);
        }

        return $this->page(BookingScreen::Times, $props);
    }

    /**
     * @return array<string, mixed>|RedirectResponse|Response|JsonResponse
     */
    private function timeProps(Request $request, BookingFlowContext $flow, TimeScreen $screen, bool $fragment): array|RedirectResponse|Response|JsonResponse
    {
        $type = $flow->state->patientType();

        if ($type === null) {
            return $fragment ? response('', 409) : $this->to('landing', $flow);
        }

        if ($flow->location === null) {
            return $fragment ? response('', 409) : $this->to('location', $flow);
        }

        if (! $this->slotsAllowed($request)) {
            return $this->slotsLimited($flow, $flow->location);
        }

        return $screen->present(
            $flow,
            $type,
            $flow->location,
            requested: (string) $request->query('date', $flow->state->date() ?? ''),
            monthParam: (string) $request->query('month', ''),
            notice: session('booking_notice'),
        );
    }

    public function chooseSlot(Request $request, string $slug): RedirectResponse
    {
        $flow = $this->flows->resolve($request, $slug);
        $type = $flow->state->patientType();

        if ($type === null || $flow->location === null) {
            return $this->to('landing', $flow);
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
            || ! $this->availability->isSlotAvailable(new SlotQueryData($flow->therapistId, (int) $flow->location->id, $date, $type), $time)) {
            return $this->to('time', $flow, ['date' => $date])->with('booking_notice', __('booking.errors.slot_gone'));
        }

        $flow->state->setSlot($date, $time);

        return $this->resume($flow);
    }

    // ─── Step 4: details ─────────────────────────────────────────────────────

    public function details(Request $request, string $slug, DetailsScreen $screen): RedirectResponse|Response|JsonResponse
    {
        $flow = $this->flows->resolve($request, $slug);
        $state = $flow->state;

        if ($state->patientType() === null || $state->date() === null || $state->time() === null) {
            return $this->resume($flow);
        }

        $outcome = session('booking_details');

        return $this->page(BookingScreen::Details, $screen->present(
            $flow,
            is_string($outcome) ? $outcome : null,
            BookingRateLimits::fileMatchIpLocked(BookingRateLimits::ipHash($request->ip())),
        ));
    }

    public function saveDetails(Request $request, string $slug): RedirectResponse|Response|JsonResponse
    {
        $flow = $this->flows->resolve($request, $slug);
        $state = $flow->state;
        $type = $state->patientType();

        if ($type === null || $state->date() === null || $state->time() === null) {
            return $this->resume($flow);
        }

        $typed = trim((string) $request->input('phone'));

        $result = $this->details->execute(new BookingDetailsData(
            therapistId: $flow->therapistId,
            patientType: $type,
            phone: $this->withCountryCode($typed, (string) $request->input('country', '')),
            bookingCode: $type === BookingPatientType::Returning ? (string) $request->input('booking_code') : null,
            fullName: $type === BookingPatientType::New ? (string) $request->input('full_name') : null,
            bookingFor: $type === BookingPatientType::New ? (string) $request->input('booking_for', 'me') : null,
            bookerName: $type === BookingPatientType::New ? (string) $request->input('booker_name') : null,
            turnstileToken: (string) $request->input('cf-turnstile-response', ''),
            honeypot: $this->honeypot($request),
            ip: $request->ip(),
        ));

        // The phone is kept for every answer that parsed it, so "Try again" and "Continue as a new
        // patient" do not ask for it twice. The booking code is never kept after a miss, nor flashed back.
        if ($result->phone !== null) {
            $state->setPhone($result->phone);
        }

        $back = $this->to('details', $flow);
        $input = [
            'phone' => $typed,
            'full_name' => (string) $request->input('full_name'),
            'booking_for' => (string) $request->input('booking_for'),
            'booker_name' => (string) $request->input('booker_name'),
        ];

        if ($type === BookingPatientType::New && in_array($result->status, [Details::ACCEPTED, Details::CODE_SENT], true)) {
            $state->setForWhom(
                BookingForWhom::tryFrom((string) $request->input('booking_for')) ?? BookingForWhom::Me,
                BookingPatientName::clean((string) $request->input('booker_name')),
            );
        }

        switch ($result->status) {
            case Details::MATCHED:
                $state->setCodeMatch((int) $result->accountId, (string) $result->fingerprint);

                if ($result->patientId !== null) {
                    $state->setPatient($result->patientId);
                }

                return $this->resume($flow);

            case Details::ACCEPTED:
            case Details::CODE_SENT:
                $state->setFullName((string) $result->fullName);

                return $this->resume($flow);

            case Details::NO_MATCH:
            case Details::LOCKED:
                $state->clearFileMatch();

                return $back->withInput($input)->with('booking_details', $result->status);

            case Details::INVALID_PHONE:
                return $back->withInput($input)->withErrors(['phone' => $this->phoneError((string) $result->phoneError)]);

            case Details::INVALID_BOOKING_CODE:
                return $back->withInput($input)->withErrors(['booking_code' => __('booking.errors.booking_code')]);

            case Details::INVALID_BOOKER:
                return $back->withInput($input)->withErrors(['booker_name' => __('booking.errors.booker_name')]);

            case Details::INVALID_NAME:
                return $back->withInput($input)->withErrors(['full_name' => __('booking.errors.name')]);

            case Details::TURNSTILE_FAILED:
                return $back->withInput($input)->withErrors(['turnstile' => __('booking.errors.turnstile')]);

            case Details::RATE_LIMITED:
                return $back->withInput($input)->withErrors(['phone' => $this->codeWaitMessage((int) $result->retryAfterSeconds)]);

            case Details::PENDING_LIMIT:
            case Details::UPCOMING_LIMIT:
                return $this->limitNotice($flow, $result->status);

            case Details::HONEYPOT:
                // A bot sees the screen of a real pending request. Nothing was looked up or stored.
                $state->rememberResult($state->idempotencyKey(), $this->doneScreens->decoy($flow));
                $state->resetBooking();

                return $this->to('done', $flow);

            case Details::BLOCKED:
                return $this->postedNotice($flow, $flow->location, 'blocked');

            case Details::CLOSED:
            default:
                return $this->postedNotice($flow, $flow->location, 'closed');
        }
    }

    /**
     * "Continue as a new patient" after a miss or the lock (spec 7.2 step 4 item 6): the phone stays,
     * the patient adds a name, and the time is checked again for the longer first visit (edge 17).
     */
    public function continueAsNew(Request $request, string $slug): RedirectResponse|Response|JsonResponse
    {
        $flow = $this->flows->resolve($request, $slug);
        $state = $flow->state;
        $location = $flow->location;

        // The same answer for every reason the file did not match: the link takes no new requests now.
        if ($this->openState->newPatientsPaused($flow->therapistId)) {
            return $this->postedNotice($flow, $location, 'link_paused');
        }

        $state->continueAsNew();

        $stillFits = $location !== null && $state->date() !== null && $state->time() !== null
            && $this->availability->isSlotAvailable(new SlotQueryData($flow->therapistId, (int) $location->id, (string) $state->date(), BookingPatientType::New), (string) $state->time());

        if (! $stillFits) {
            $state->clearSlot();

            return $this->to('time', $flow)->with('booking_notice', __('booking.errors.slot_gone_new'));
        }

        return $this->to('details', $flow);
    }

    // ─── Who is this booking for? (returning, more than one reachable file) ──

    public function patient(Request $request, string $slug, PatientScreen $screen): RedirectResponse|Response|JsonResponse
    {
        $flow = $this->flows->resolve($request, $slug);

        if ($this->steps->resume($flow) !== 'patient') {
            return $this->resume($flow);
        }

        return $this->page(BookingScreen::Patient, $screen->present($flow));
    }

    public function choosePatient(Request $request, string $slug): RedirectResponse|Response|JsonResponse
    {
        $flow = $this->flows->resolve($request, $slug);
        $state = $flow->state;
        $phone = $state->phone();
        $match = $state->codeMatch();

        if ($phone === null || $match === null || $state->patientType() !== BookingPatientType::Returning) {
            return $this->resume($flow);
        }

        $typed = $request->input('patient');
        $chosen = is_string($typed) ? EncryptedId::tryDecode($typed) : null;

        // The client's id is only a choice among the files the phone reaches right now, checked again.
        $patientId = $chosen === null ? null : $this->matcher->verifyAtSubmit($flow->therapistId, $this->phones->parse($phone->e164)->comparable, $match['fp'], $chosen);

        if ($patientId === null) {
            BookingRateLimits::hitFileMatchFailure($phone->phoneHash, BookingRateLimits::ipHash($request->ip()));
            $state->clearFileMatch();

            return $this->to('details', $flow)->with('booking_details', BookingRateLimits::fileMatchIpLocked(BookingRateLimits::ipHash($request->ip())) ? Details::LOCKED : Details::NO_MATCH);
        }

        // The limit is told for the file chosen: another file behind the same phone may still book.
        if ($this->limits->reached($flow->therapistId, $phone->phoneHash, (int) $flow->settings->max_upcoming_per_phone, true, $patientId) !== null) {
            return $this->limitNotice($flow, Details::UPCOMING_LIMIT);
        }

        $state->setPatient($patientId);

        return $this->resume($flow);
    }

    // ─── Step 5: code (with booking.otp_enabled, new and returning patients) ─

    public function code(Request $request, string $slug, CodeScreen $screen): RedirectResponse|Response|JsonResponse
    {
        $flow = $this->flows->resolve($request, $slug);

        if ($this->steps->resume($flow) !== 'code') {
            return $this->resume($flow);
        }

        return $this->page(BookingScreen::Code, $screen->present($flow));
    }

    public function verifyCode(Request $request, string $slug): RedirectResponse|Response|JsonResponse
    {
        $flow = $this->flows->resolve($request, $slug);
        $phone = $flow->state->phone();

        if ($phone === null || $this->steps->resume($flow) !== 'code') {
            return $this->resume($flow);
        }

        $result = $this->verifyOtp->execute($flow->therapistId, $phone->e164, (string) $request->input('code'), direct: $flow->state->patientType() === BookingPatientType::Returning);

        // The code proved the number: now its strikes and limits can be told without telling a stranger.
        if ($result->refusal === R::BLOCKED) {
            return $this->postedNotice($flow, $flow->location, 'blocked');
        }

        if ($result->refusal !== null) {
            return $this->limitNotice($flow, $result->refusal);
        }

        return match ($result->status) {
            Verify::VERIFIED => $this->resume($flow),
            Verify::WRONG_CODE => $this->to('code', $flow)->withErrors(['code' => trans_choice('booking.errors.code_wrong', (int) $result->attemptsLeft, ['left' => $result->attemptsLeft])]),
            Verify::LOCKED => $this->to('details', $flow)->withErrors(['code' => __('booking.errors.code_locked')]),
            Verify::TOO_MANY => $this->to('details', $flow)->withErrors(['code' => __('booking.errors.code_too_many')]),
            default => $this->to('details', $flow)->withErrors(['code' => __('booking.errors.code_expired')]),
        };
    }

    // ─── Step 6: review and submit ───────────────────────────────────────────

    public function review(Request $request, string $slug, ReviewScreen $screen): RedirectResponse|Response|JsonResponse
    {
        $flow = $this->flows->resolve($request, $slug);

        if ($this->steps->resume($flow) !== 'review') {
            return $this->resume($flow);
        }

        return $this->page(BookingScreen::Review, $screen->present($flow));
    }

    public function submit(Request $request, string $slug): RedirectResponse|Response|JsonResponse
    {
        $flow = $this->flows->resolve($request, $slug);
        $state = $flow->state;

        if ($this->steps->resume($flow) !== 'review') {
            return $this->resume($flow);
        }

        $location = $flow->location;
        $key = $state->idempotencyKey();
        $type = $state->patientType() ?? BookingPatientType::New;

        $result = $this->create->execute(new CreateBookingRequestData(
            therapistId: $flow->therapistId,
            therapistLocationId: (int) $state->locationId(),
            date: (string) $state->date(),
            startTime: (string) $state->time(),
            patientType: $type,
            patientId: $type === BookingPatientType::Returning ? $state->patientId() : null,
            fullName: $type === BookingPatientType::New ? $state->fullName() : null,
            consent: $request->boolean('consent'),
            idempotencyKey: $key,
            turnstileToken: (string) $request->input('cf-turnstile-response', ''),
            honeypot: $this->honeypot($request),
            ip: $request->ip(),
            utm: $state->utm(),
            src: $state->src(),
            visitorHash: $this->visitorIdentity->forSubmit($request, $flow->therapistId),
            locale: PublicLocale::normalize(app()->getLocale()),
            bookingFor: $type === BookingPatientType::New ? $state->bookingFor()->value : null,
            bookerName: $type === BookingPatientType::New ? $state->bookerName() : null,
            bookingCodeFingerprint: $type === BookingPatientType::Returning ? ($state->codeMatch()['fp'] ?? null) : null,
        ));

        switch ($result->status) {
            case R::CONFIRMED:
            case R::PENDING:
                $state->rememberResult($key, $this->doneScreens->forResult($result, $flow));
                $state->resetBooking();

                return $this->to('done', $flow);

            case R::HONEYPOT:
            case R::ALREADY_PENDING:
            case R::DAILY_LIMIT_DISGUISED:
                // A bot, or an unproven phone with a request already waiting or at the created per phone
                // limit: the screen of a real pending request, with a decoy link, and the booking is finished
                // here as after a real one. Nothing was created and nobody is notified (spec 15.4 item 1, edge 55).
                $state->rememberResult($key, $this->doneScreens->decoy($flow));
                $state->resetBooking();

                return $this->to('done', $flow);

            case R::REPLAYED:
                if (($state->result()['key'] ?? null) === $key) {
                    return $this->to('done', $flow);
                }

                // A second submit of the same booking that raced the first in this session: the same done
                // screen with the same manage link, derived again from the request (spec 13.1), and the
                // booking is finished here too.
                $state->rememberResult($key, $this->doneScreens->forResult($result, $flow));
                $state->resetBooking();

                return $this->to('done', $flow);

            case R::FILE_NOT_FOUND:
                // The same neutral answer as the details step (spec 11.2.4, edge 43).
                $state->clearFileMatch();

                return $this->to('details', $flow)
                    ->with('booking_details', BookingRateLimits::fileMatchIpLocked(BookingRateLimits::ipHash($request->ip())) ? Details::LOCKED : Details::NO_MATCH);

            case R::PATIENT_BUSY:
                $state->clearSlot();

                return $this->to('time', $flow)->with('booking_notice', __('booking.errors.patient_busy'));

            case R::SLOT_UNAVAILABLE:
                $state->clearSlot();

                // A time that never could be booked says why; only a time someone else holds is "just taken".
                if (! in_array($result->reason, [null, AvailabilityDiagnostics::REFUSAL_TAKEN], true)) {
                    return $this->to('time', $flow)->with('booking_notice', __('booking.errors.time_'.$result->reason));
                }

                // The other times, with the session length they are for and the zone, in the page language.
                return $this->takenScreen($flow, $location, $result->nextSlots,
                    $result->nextSlots[0]->durationMin ?? ($type === BookingPatientType::Returning ? (int) $flow->settings->returning_duration_min : (int) $flow->settings->new_duration_min));

            case R::NOT_VERIFIED:
                return $this->to('details', $flow)->withErrors(['phone' => __('booking.errors.verify_again')]);

            case R::TURNSTILE_FAILED:
                return $this->to('review', $flow)->withErrors(['turnstile' => __('booking.errors.turnstile')]);

            case R::INVALID_INPUT:
                return $this->invalidInput($result, $flow);

            case R::RATE_LIMITED:
                return $this->postedNotice($flow, $location, 'rate_limited', [
                    'minutes' => max(1, (int) ceil($result->retryAfterSeconds / 60)),
                ], 429);

            case R::PENDING_LIMIT:
            case R::UPCOMING_LIMIT:
                return $this->limitNotice($flow, $result->status);

            case R::LINK_PAUSED:
                return $this->postedNotice($flow, $location, 'link_paused');

            case R::BLOCKED:
                return $this->postedNotice($flow, $location, 'blocked');

            case R::CLOSED:
            default:
                return $this->postedNotice($flow, $location, 'closed');
        }
    }

    private function invalidInput(R $result, BookingFlowContext $flow): RedirectResponse
    {
        $errors = $result->errors;

        // The action words this one in English only.
        if (isset($errors['consent'])) {
            $errors['consent'] = [__('booking.errors.consent')];
        }

        if (isset($errors['full_name']) || isset($errors['booking_code']) || isset($errors['patient_id'])) {
            return $this->to('details', $flow)->withErrors($errors);
        }

        if (isset($errors['date']) || isset($errors['start_time'])) {
            $flow->state->clearSlot();

            return $this->to('time', $flow);
        }

        return $this->to('review', $flow)->withErrors($errors);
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

    public function done(Request $request, string $slug, DoneScreen $screen): RedirectResponse|Response|JsonResponse
    {
        $flow = $this->flows->resolve($request, $slug);
        $result = $flow->state->result();

        if ($result === null) {
            return $this->to('landing', $flow);
        }

        return $this->page(BookingScreen::Done, $screen->present($flow, $result));
    }

    /**
     * Where the language switch of a screen answered straight from a post lands (a notice, "This time was
     * just taken"): the same screen again, now in the new language. Nothing remembered: the step to resume.
     */
    public function screen(Request $request, string $slug): RedirectResponse|Response|JsonResponse
    {
        $flow = $this->flows->resolve($request, $slug);
        $screen = $flow->state->screen();

        if ($screen === null) {
            return $this->resume($flow);
        }

        $location = $this->pages->offeredLocation($flow->therapistId, is_numeric($screen['location_id'] ?? null) ? (int) $screen['location_id'] : null);

        if ($screen['view'] === 'taken') {
            return $this->takenScreen($flow, $location, array_values((array) ($screen['slots'] ?? [])), (int) ($screen['duration'] ?? 0));
        }

        return $this->postedNotice($flow, $location, (string) $screen['kind'], (array) ($screen['replace'] ?? []), (int) ($screen['status'] ?? 200));
    }

    // ─── Shared helpers ──────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $query
     */
    private function to(string $step, BookingFlowContext $flow, array $query = []): RedirectResponse
    {
        return redirect()->route('booking.public.'.$step, ['slug' => $flow->slug] + $query);
    }

    private function resume(BookingFlowContext $flow): RedirectResponse
    {
        return $this->to($this->steps->resume($flow), $flow);
    }

    private function slotsAllowed(Request $request): bool
    {
        return BookingRateLimits::attemptSlots(BookingRateLimits::ipHash($request->ip()));
    }

    private function slotsLimited(BookingFlowContext $flow, ?TherapistLocation $location): Response|JsonResponse
    {
        return $this->page(BookingScreen::Notice, $this->notices->present($flow, $location, 'rate_limited_slots'), 429);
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
     * "You already have a request waiting" or "Booking limit reached", with how many and with whom.
     */
    private function limitNotice(BookingFlowContext $flow, string $kind): Response|JsonResponse
    {
        return $this->postedNotice($flow, $flow->location, $kind, [
            'count' => (int) $flow->settings->max_upcoming_per_phone,
            'therapist' => BookingTherapistName::for($flow->therapist),
        ]);
    }

    /**
     * A notice answered straight from a form post. The language switch on it is a GET, so it goes to
     * /screen, which shows this notice again in the other language instead of the step the post came from.
     *
     * @param  array<string, int|string>  $replace
     */
    private function postedNotice(BookingFlowContext $flow, ?TherapistLocation $location, string $kind, array $replace = [], int $status = 200): Response|JsonResponse
    {
        $flow->state->rememberScreen(['view' => 'notice', 'kind' => $kind, 'replace' => $replace, 'location_id' => $location?->id, 'status' => $status]);

        return $this->page(BookingScreen::Notice, $this->notices->present($flow, $location, $kind, $replace, switchable: true), $status);
    }

    /**
     * "This time was just taken" with the other times (A17), remembered like a posted notice. The times are
     * kept as day and start only: the patient picks one, and choosing it checks it again.
     *
     * @param  list<SlotData|array{date: string, startTime: string}>  $slots
     */
    private function takenScreen(BookingFlowContext $flow, ?TherapistLocation $location, array $slots, int $duration): Response|JsonResponse
    {
        $flow->state->rememberScreen([
            'view' => 'taken',
            'slots' => array_map(fn (SlotData|array $slot): array => $slot instanceof SlotData
                ? ['date' => $slot->date, 'startTime' => $slot->startTime]
                : ['date' => (string) $slot['date'], 'startTime' => (string) $slot['startTime']], $slots),
            'duration' => $duration,
            'location_id' => $location?->id,
        ]);

        return $this->page(BookingScreen::Taken, $this->taken->present($flow, $location, $slots, $duration));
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

    /**
     * @param  array<string, mixed>  $props
     */
    private function page(BookingScreen $screen, array $props, int $status = 200): Response|JsonResponse
    {
        return BookingPageResponse::make($screen, $props, $status);
    }

    /** The short wait between two codes reads as that, not as "too many codes". */
    private function codeWaitMessage(int $seconds): string
    {
        if ($seconds <= BookingRateLimits::cooldownSeconds()) {
            return trans_choice('booking.errors.otp_cooldown', max(1, $seconds), ['seconds' => max(1, $seconds)]);
        }

        $minutes = max(1, (int) ceil($seconds / 60));

        return trans_choice('booking.errors.otp_rate_limited', $minutes, ['minutes' => $minutes]);
    }
}
