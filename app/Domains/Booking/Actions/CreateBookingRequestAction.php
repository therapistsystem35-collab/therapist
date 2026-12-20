<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Security\Actions\VerifyTurnstileTokenAction;
use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Booking\DTO\BookingConfirmationInput;
use App\Domains\Booking\DTO\BookingConfirmationResult;
use App\Domains\Booking\DTO\CreateBookingRequestData;
use App\Domains\Booking\DTO\CreateBookingRequestResult;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingForWhom;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestSource;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Events\BookingConfirmedDirectly;
use App\Domains\Booking\Events\BookingLinkPaused;
use App\Domains\Booking\Events\BookingRequestCreated;
use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Repositories\LocationSettingsRepository;
use App\Domains\Booking\Services\BookingConfirmationService;
use App\Domains\Booking\Services\BookingLinkPause;
use App\Domains\Booking\Services\BookingLockService;
use App\Domains\Booking\Services\BookingOpenGate;
use App\Domains\Booking\Services\BookingPhoneLimits;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Services\BookingPhoneStanding;
use App\Domains\Booking\Services\BookingTokenService;
use App\Domains\Booking\Services\ReturningPatientMatcher;
use App\Domains\Booking\Services\SessionPhoneResolver;
use App\Domains\Booking\Support\BookingCodeInput;
use App\Domains\Booking\Support\BookingPatientName;
use App\Domains\Booking\Support\BookingPhone;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Booking\Support\SessionPhone;
use App\Domains\Booking\Support\SubmitPlaces;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * "Confirm booking" or "Send request" on the review screen (spec 7.2 step 6, 11.1, 11.2, 15.3).
 *
 * Before the transaction: honeypot, Turnstile, input shape, submit rate limit (3 per IP per day).
 * Abusive traffic never queues on the lock.
 *
 * Inside one transaction, the therapist lock is the first statement. Everything that decides the
 * outcome runs after it: the open gate, location, session phone, the file match, idempotency replay,
 * the flood pause, strikes, the slot (pending path), the created per phone counter and the limits.
 * Facts about the link and the slot come before facts about the phone, so they read the same for every
 * phone. The commit releases the lock. This class holds no availability rule of its own:
 * IAvailabilityService is the one engine.
 *
 * Before proof (a new patient on the public link with no verified code), no answer tells whether the
 * phone has a request waiting or reached the created per phone limit: both look like a sent request and
 * create nothing (spec 15.4 item 1). The upcoming limit sounds like a blocked number.
 *
 * Routes: a returning patient whose phone and file number match a file of this therapist is
 * confirmed directly, with no code, if the slot has room and the patient has no overlapping
 * appointment; no match creates nothing and counts as a failed match.
 * A new patient gets a pending request, which holds a place only when its phone passed a code.
 * Nothing is sent to the patient.
 */
final class CreateBookingRequestAction
{
    public function __construct(
        private readonly VerifyTurnstileTokenAction $turnstile,
        private readonly BookingLockService $lock,
        private readonly BookingOpenGate $gate,
        private readonly LocationSettingsRepository $locations,
        private readonly SessionPhoneResolver $sessionPhones,
        private readonly BookingPhoneService $phones,
        private readonly BookingPhoneStanding $standing,
        private readonly IBookingRequestRepository $requests,
        private readonly ReturningPatientMatcher $matcher,
        private readonly IAvailabilityService $availability,
        private readonly BookingConfirmationService $confirmation,
        private readonly BookingTokenService $tokens,
        private readonly AppointmentClock $clock,
        private readonly BookingPhoneLimits $limits,
        private readonly BookingLinkPause $pause,
        private readonly AuditLogService $audit,
    ) {}

    public function execute(CreateBookingRequestData $data): CreateBookingRequestResult
    {
        // A bot filled the hidden field: look successful, create nothing.
        if ($data->honeypot !== null && trim($data->honeypot) !== '') {
            return new CreateBookingRequestResult(CreateBookingRequestResult::HONEYPOT);
        }

        try {
            $this->turnstile->execute($data->turnstileToken, $data->ip);
        } catch (ValidationException) {
            return new CreateBookingRequestResult(CreateBookingRequestResult::TURNSTILE_FAILED);
        }

        $fullName = null;
        $errors = $this->validate($data, $fullName);

        if ($errors !== []) {
            return new CreateBookingRequestResult(CreateBookingRequestResult::INVALID_INPUT, errors: $errors);
        }

        $ipHash = BookingRateLimits::ipHash($data->ip);

        return $this->limited(
            $ipHash,
            fn (SubmitPlaces $places): CreateBookingRequestResult => DB::transaction(fn (): CreateBookingRequestResult => $this->decide($data, $fullName, $ipHash, $places)),
        );
    }

    /**
     * The patient portal (spec 8): the viewer is signed in, so there is no bot check, no file number
     * and no code. The phone is the viewer's own, the patient is one of the viewer's visible patients
     * (own file or an active guardian link), always a returning patient, and the same limits, strikes,
     * strike limit, capacity lock and slot check apply as on the public link.
     */
    public function executeForPortal(CreateBookingRequestData $data, User $viewer): CreateBookingRequestResult
    {
        $portal = new CreateBookingRequestData(
            therapistId: $data->therapistId,
            therapistLocationId: $data->therapistLocationId,
            date: $data->date,
            startTime: $data->startTime,
            patientType: BookingPatientType::Returning,
            patientId: $data->patientId,
            fullName: null,
            consent: $data->consent,
            idempotencyKey: $data->idempotencyKey,
            turnstileToken: '',
            honeypot: null,
            ip: $data->ip,
            source: BookingRequestSource::PatientPortal,
            locale: $data->locale,
        );

        $errors = $this->validate($portal, $fullName);

        if ($errors !== []) {
            return new CreateBookingRequestResult(CreateBookingRequestResult::INVALID_INPUT, errors: $errors);
        }

        try {
            $phone = $this->phones->parse((string) $viewer->phone);
        } catch (InvalidBookingPhoneException) {
            return new CreateBookingRequestResult(CreateBookingRequestResult::INVALID_INPUT, errors: [
                'phone' => ['Add a valid mobile number to your profile to book online.'],
            ]);
        }

        $ipHash = BookingRateLimits::ipHash($data->ip);
        $sessionPhone = new SessionPhone($portal->therapistId, $phone->hash, $phone->e164, otpVerified: false);

        return $this->limited(
            $ipHash,
            fn (SubmitPlaces $places): CreateBookingRequestResult => DB::transaction(fn (): CreateBookingRequestResult => $this->decide($portal, null, $ipHash, $places, $sessionPhone)),
        );
    }

    /**
     * The limits around one submit. The attempt is counted for good. The places in the created counters
     * (the IP's here, the phone's recorded by create()) are given back unless a request was created, and
     * also when anything throws, the commit included.
     *
     * @param  Closure(SubmitPlaces): CreateBookingRequestResult  $run
     */
    private function limited(string $ipHash, Closure $run): CreateBookingRequestResult
    {
        if (! BookingRateLimits::spendAttempt($ipHash)) {
            return new CreateBookingRequestResult(
                CreateBookingRequestResult::RATE_LIMITED,
                retryAfterSeconds: BookingRateLimits::attemptRetryAfter($ipHash),
            );
        }

        if (! BookingRateLimits::spendCreatedIp($ipHash)) {
            return new CreateBookingRequestResult(
                CreateBookingRequestResult::RATE_LIMITED,
                retryAfterSeconds: BookingRateLimits::createdIpRetryAfter($ipHash),
            );
        }

        $places = new SubmitPlaces;

        try {
            $result = $run($places);
        } catch (Throwable $e) {
            $this->giveBack($ipHash, $places);

            throw $e;
        }

        if (! $result->created()) {
            $this->giveBack($ipHash, $places);
        }

        return $result;
    }

    private function giveBack(string $ipHash, SubmitPlaces $places): void
    {
        BookingRateLimits::refundCreatedIp($ipHash);

        if ($places->phoneHash !== null) {
            BookingRateLimits::refundCreatedPhone($places->phoneHash);
        }
    }

    private function decide(CreateBookingRequestData $data, ?string $fullName, string $ipHash, SubmitPlaces $places, ?SessionPhone $portalPhone = null): CreateBookingRequestResult
    {
        $therapistId = $data->therapistId;
        $portal = $data->source === BookingRequestSource::PatientPortal;

        // First statement: every read below sees what the previous holder committed.
        $this->lock->acquireForTherapist($therapistId);

        $settings = $this->gate->openSettingsFor($therapistId);

        if ($settings === null) {
            return new CreateBookingRequestResult(CreateBookingRequestResult::CLOSED);
        }

        // A foreign, deleted or not offered location looks identical to a closed page.
        $location = $this->locations->findOwnedLocation($therapistId, $data->therapistLocationId);
        $offered = $location !== null
            && ($this->locations->settingsByLocation($therapistId)->get($location->id)?->offered ?? false);

        if (! $offered) {
            return new CreateBookingRequestResult(CreateBookingRequestResult::CLOSED);
        }

        $session = $portalPhone ?? $this->sessionPhones->resolve($therapistId);
        $phone = $session !== null ? $this->parseSession($session) : null;

        if ($session === null || $phone === null) {
            return new CreateBookingRequestResult(CreateBookingRequestResult::NOT_VERIFIED);
        }

        // With codes on, a new patient's phone must have passed one. A returning patient proves the file
        // with the phone and booking code instead and needs no WhatsApp code.
        if (! $portal && $data->patientType === BookingPatientType::New && (bool) config('booking.otp_enabled') && ! $session->otpVerified) {
            return new CreateBookingRequestResult(CreateBookingRequestResult::NOT_VERIFIED);
        }

        $patientId = null;

        if ($data->patientType === BookingPatientType::Returning) {
            // The file match again, under the lock (spec 7.2 step 4, 11.2). Before the strike check, so a
            // blocked message is only ever shown to someone who matched a file.
            $patientId = $portal
                ? ($this->matcher->isCandidate($therapistId, $phone->comparable, (int) $data->patientId) ? (int) $data->patientId : null)
                : $this->matchAtSubmit($therapistId, $phone, $data, $ipHash);

            if ($patientId === null) {
                return $this->fileNotFound($therapistId, $phone, $ipHash, $portal);
            }
        }

        // Same patient, same key: the first answer again. Skips the limits so a second
        // submit cannot fail "1 pending per phone" against itself. The key is scoped to this therapist,
        // this phone and this browser's key, so a replay only ever finds the request it made itself, and
        // it tells nothing about the phone to anyone else.
        $storedKey = hash('sha256', $therapistId.'|'.$phone->hash.'|'.$data->idempotencyKey);
        $existing = $this->requests->findByIdempotencyKey($storedKey);

        if ($existing !== null) {
            return new CreateBookingRequestResult(CreateBookingRequestResult::REPLAYED, request: $existing, plainToken: $this->replayToken($existing));
        }

        // The flood pause stops new pending requests only (spec 15.2, edge 33): a matched returning patient
        // or a portal booking is confirmed directly and adds none. It is a fact about the link, answered
        // before the strike check and every per phone limit, so during a pause every new patient hears the
        // same thing, a struck phone included.
        if ($patientId === null && $this->pause->isPaused($therapistId)) {
            DB::afterCommit(fn () => BookingLinkPaused::dispatch($therapistId));

            return new CreateBookingRequestResult(CreateBookingRequestResult::LINK_PAUSED);
        }

        // After the file match, so on the returning path a blocked message is only shown after a match. An
        // unproven new patient phone still hears it while codes are off (spec 15.4 item 1.4). Only the
        // admin's blocklist closes a number; missed visits never do.
        if ($this->standing->refused($therapistId, $phone->hash)) {
            return new CreateBookingRequestResult(CreateBookingRequestResult::BLOCKED);
        }

        return $this->create($data, $fullName, $ipHash, $settings, $phone, $session, $patientId, $storedKey, $places);
    }

    /**
     * The created per phone counter, the limits on pending requests and upcoming bookings, the slot, and the
     * write. Runs under the therapist lock. A place taken in the counter is recorded in $places, so limited()
     * can give it back; nothing is given back here.
     *
     * On the pending path the slot is checked before anything about the phone: a taken time reads the same
     * for every phone, and the answers that must look like a sent request (ALREADY_PENDING,
     * DAILY_LIMIT_DISGUISED) do the same work as a real one up to the write.
     */
    private function create(
        CreateBookingRequestData $data,
        ?string $fullName,
        string $ipHash,
        BookingSettings $settings,
        BookingPhone $phone,
        SessionPhone $session,
        ?int $patientId,
        string $storedKey,
        SubmitPlaces $places,
    ): CreateBookingRequestResult {
        $therapistId = $data->therapistId;
        $portal = $data->source === BookingRequestSource::PatientPortal;
        // A matched returning patient (phone and file number, or a signed in portal viewer) is confirmed
        // directly. A new patient always waits for the therapist.
        $direct = $patientId !== null;
        $unproven = $this->unproven($direct, $portal, $session, $patientId !== null);

        // Worked out for every path that gets this far, the disguised answers included.
        $uuid = (string) Str::uuid();
        $token = $this->tokens->forRequest($uuid);
        $settings = $settings->at($this->locations->settingsByLocation($therapistId)->get($data->therapistLocationId));
        $duration = $data->patientType === BookingPatientType::Returning
            ? (int) $settings->returning_duration_min
            : (int) $settings->new_duration_min;
        $ownerId = $this->phones->findPhoneOwner($phone)?->id;

        // Sized with the length the request stores, so the request and every later re-check agree. A direct
        // confirm checks its slot in the confirmation, under the same lock.
        if (! $direct && ! $this->availability->isSlotAvailable(new SlotQueryData($therapistId, $data->therapistLocationId, $data->date, $data->patientType, durationMin: $duration), $data->startTime)) {
            return $this->slotUnavailable($data);
        }

        if (! BookingRateLimits::spendCreatedPhone($phone->hash)) {
            return $unproven
                ? new CreateBookingRequestResult(CreateBookingRequestResult::DAILY_LIMIT_DISGUISED)
                : new CreateBookingRequestResult(
                    CreateBookingRequestResult::RATE_LIMITED,
                    retryAfterSeconds: BookingRateLimits::createdPhoneRetryAfter($phone->hash),
                );
        }

        $places->phoneHash = $phone->hash;

        // A direct confirm adds no pending row, so the one pending per phone limit skips it (edge 55).
        $limit = $this->limits->reached($therapistId, $phone->hash, (int) $settings->max_upcoming_per_phone, $direct, $patientId);

        if ($limit !== null) {
            return new CreateBookingRequestResult($unproven ? $this->disguised($limit) : $limit);
        }

        if ($direct) {
            $result = $this->confirmation->confirm(new BookingConfirmationInput(
                therapistId: $therapistId,
                therapistLocationId: $data->therapistLocationId,
                date: $data->date,
                startTime: $data->startTime,
                patientType: $data->patientType,
                patientId: $patientId,
                durationMin: $duration,
                phoneHash: $phone->hash,
                phoneE164: $phone->e164,
                phoneOwnerUserId: $ownerId !== null ? (int) $ownerId : null,
                ipHash: $ipHash,
                storedIdempotencyKey: $storedKey,
                manageTokenHash: $this->tokens->hash($token),
                consent: $data->consent,
                source: $data->source,
                utm: $data->utm,
                src: $data->src,
                visitorHash: $data->visitorHash,
                requestUuid: $uuid,
                locale: $data->locale,
                verificationMethod: $portal ? 'portal' : 'booking_code',
            ));

            return match ($result->status) {
                BookingConfirmationResult::CONFIRMED => $this->confirmed($result, $token),
                BookingConfirmationResult::SLOT_FULL => $this->slotUnavailable($data),
                BookingConfirmationResult::PATIENT_BUSY => new CreateBookingRequestResult(CreateBookingRequestResult::PATIENT_BUSY),
                // The file went between the match and the appointment (spec 11.2.4): nothing is created.
                default => $this->fileNotFound($therapistId, $phone, $ipHash, $portal),
            };
        }

        return $this->createPending($data, $settings, $phone, $session->otpVerified, $storedKey, $uuid, $token, $duration, $ownerId !== null ? (int) $ownerId : null, $fullName, $ipHash, $patientId);
    }

    /**
     * The public code match again under the lock (spec 7.2 step 4.5, 11.2), refused outright while the returning
     * option is locked. The session passes the fingerprint of the matched code; a caller with only the typed
     * code is matched by phone and code first. The chosen file is always checked against the files the
     * phone reaches now: the client's patient id is never trusted.
     */
    private function matchAtSubmit(int $therapistId, BookingPhone $phone, CreateBookingRequestData $data, string $ipHash): ?int
    {
        if (BookingRateLimits::fileMatchLocked($phone->hash, $ipHash)) {
            return null;
        }

        $fingerprint = $data->bookingCodeFingerprint;

        if ($fingerprint === null) {
            $fingerprint = $this->matcher->matchAccount($therapistId, $phone->comparable, (string) $data->bookingCode)['fingerprint'] ?? null;
        }

        if ($fingerprint === null) {
            return null;
        }

        return $this->matcher->verifyAtSubmit($therapistId, $phone->comparable, $fingerprint, $data->patientId);
    }

    /**
     * A patient on the public link whose phone nothing has proven: no file match, no portal login,
     * no verified code. A limit answer here would tell a stranger about the number (spec 15.4 item 1).
     */
    private function unproven(bool $direct, bool $portal, SessionPhone $session, bool $fileMatched): bool
    {
        return ! $direct && ! $portal && ! $session->otpVerified && ! $fileMatched;
    }

    /**
     * What an unproven phone hears at a limit: a duplicate looks like any sent request and creates
     * nothing (as DAILY_LIMIT_DISGUISED does), the upcoming limit sounds like a blocked number. Some
     * disclosure stays while OTP is off.
     */
    private function disguised(string $limit): string
    {
        return $limit === CreateBookingRequestResult::PENDING_LIMIT
            ? CreateBookingRequestResult::ALREADY_PENDING
            : CreateBookingRequestResult::BLOCKED;
    }

    /**
     * The manage link of a replayed request (spec 13.1, edge 2): derived again from its uuid, so a second
     * submit shows the same link the first one did and the patient never loses it. Only when it still
     * opens the request: after a key rotation the stored hash no longer matches, and the replay then shows
     * no link rather than a dead one.
     */
    private function replayToken(BookingRequest $request): ?string
    {
        $token = $this->tokens->forRequest((string) $request->uuid);

        return hash_equals((string) $request->manage_token_hash, $this->tokens->hash($token)) ? $token : null;
    }

    /**
     * One answer for every reason a file did not match. On the public link it counts toward the lock.
     */
    private function fileNotFound(int $therapistId, BookingPhone $phone, string $ipHash, bool $portal): CreateBookingRequestResult
    {
        if ($portal) {
            return new CreateBookingRequestResult(CreateBookingRequestResult::INVALID_INPUT, errors: [
                'patient_id' => ['This patient can no longer be booked online. Please contact the clinic.'],
            ]);
        }

        BookingRateLimits::hitFileMatchFailure($phone->hash, $ipHash);

        return new CreateBookingRequestResult(CreateBookingRequestResult::FILE_NOT_FOUND);
    }

    private function confirmed(BookingConfirmationResult $result, string $token): CreateBookingRequestResult
    {
        $confirmedId = (int) $result->request->id;
        DB::afterCommit(fn () => BookingConfirmedDirectly::dispatch($confirmedId));

        return new CreateBookingRequestResult(
            CreateBookingRequestResult::CONFIRMED,
            request: $result->request,
            plainToken: $token,
            appointmentId: (int) $result->appointment?->id,
        );
    }

    private function createPending(
        CreateBookingRequestData $data,
        BookingSettings $settings,
        BookingPhone $phone,
        bool $phoneVerified,
        string $storedKey,
        string $uuid,
        string $token,
        int $duration,
        ?int $ownerId,
        ?string $fullName,
        string $ipHash,
        ?int $matchedPatientId = null,
    ): CreateBookingRequestResult {
        $zone = $this->clock->practiceZone($data->therapistId);
        $slotStart = $this->clock->localToInstant($data->date, $data->startTime, $zone);
        $windowEnd = CarbonImmutable::now()->addHours((int) $settings->response_window_hours);
        // Spec 9.3: the earlier of the response window and the slot start.
        $expiresAt = $slotStart->lt($windowEnd) ? $slotStart : $windowEnd;

        $request = $this->requests->create([
            'uuid' => $uuid,
            'therapist_id' => $data->therapistId,
            'therapist_location_id' => $data->therapistLocationId,
            // A returning patient on the public link whose phone was not verified waits as a pending request
            // on the file the match found; the portal passes the id itself.
            'patient_id' => $data->patientType === BookingPatientType::Returning ? ($matchedPatientId ?? $data->patientId) : null,
            'phone_owner_user_id' => $ownerId,
            'source' => $data->source->value,
            'patient_type' => $data->patientType->value,
            'confirmed_directly' => false,
            'date' => $data->date,
            'start_time' => $data->startTime,
            'duration_min' => $duration,
            'timezone_snapshot' => $zone,
            'status' => BookingRequestStatus::Pending->value,
            'phone_e164' => $phone->e164,
            'phone_hash' => $phone->hash,
            'phone_verified' => $phoneVerified,
            'locale' => $data->locale,
            'full_name' => $fullName,
            'booking_for' => $data->patientType === BookingPatientType::New ? BookingForWhom::tryFrom((string) $data->bookingFor)?->value : null,
            'booker_name' => $data->patientType === BookingPatientType::New && $data->bookingFor !== BookingForWhom::Me->value
                ? BookingPatientName::clean($data->bookerName)
                : null,
            'utm' => $data->utm,
            'src' => $data->src,
            'visitor_hash' => $data->visitorHash,
            'manage_token_hash' => $this->tokens->hash($token),
            'idempotency_key' => $storedKey,
            // A naive timestamp stored in the app zone, like the engine reads it.
            'expires_at' => $expiresAt->setTimezone((string) config('app.timezone')),
            'ip_hash' => $ipHash,
        ]);

        // A new patient on a phone that already has a file here (own file, or guardian of a dependent).
        // The patient gets the normal answer; the therapist sees the file on the request.
        $phoneHasFile = $data->source !== BookingRequestSource::PatientPortal
            && $data->patientType === BookingPatientType::New
            && $this->matcher->phoneHasFile($data->therapistId, $phone->comparable);

        $this->audit->log(
            action: 'booking_request.created',
            newValues: [
                'status' => BookingRequestStatus::Pending->value,
                'source' => $data->source->value,
                'patient_type' => $data->patientType->value,
                'date' => $data->date,
                'start_time' => $data->startTime,
                'duration_min' => $duration,
                'therapist_location_id' => $data->therapistLocationId,
                'consent' => $data->consent,
                'otp_verified' => $phoneVerified,
                ...($phoneHasFile ? ['phone_has_file' => true] : []),
            ],
            entityType: 'booking_request',
            entityId: (int) $request->id,
            actorType: AuditActorType::Patient,
            withoutActor: true,
            // A visitor on the public link keeps only the hashed IP (Part C, PB2); the portal is signed in.
            hashClientIp: $data->source === BookingRequestSource::PatientPortal ? null : BookingRateLimits::auditIpHash(...),
        );

        $createdId = (int) $request->id;
        DB::afterCommit(fn () => BookingRequestCreated::dispatch($createdId));

        return new CreateBookingRequestResult(CreateBookingRequestResult::PENDING, request: $request, plainToken: $token);
    }

    /**
     * "This time was just taken" (spec 7.2 step 3.1, edge 42): the free times that day nearest to the one
     * asked for, earlier or later, then the next days.
     */
    private function slotUnavailable(CreateBookingRequestData $data): CreateBookingRequestResult
    {
        $query = new SlotQueryData($data->therapistId, $data->therapistLocationId, $data->date, $data->patientType);

        return new CreateBookingRequestResult(
            CreateBookingRequestResult::SLOT_UNAVAILABLE,
            nextSlots: $this->availability->nearestSlots($query, $data->startTime, max(1, (int) config('booking.taken_alternatives', 3))),
            reason: $this->availability->refusal($query, $data->startTime),
        );
    }

    /**
     * Rebuilds the phone from the session and refuses a mismatch, so a phone never comes from the
     * client and a tampered session cannot be reused.
     */
    private function parseSession(SessionPhone $session): ?BookingPhone
    {
        try {
            $phone = $this->phones->parse($session->e164);
        } catch (InvalidBookingPhoneException) {
            return null;
        }

        return hash_equals($session->phoneHash, $phone->hash) ? $phone : null;
    }

    /**
     * Shape rules only. Anything that needs the database runs inside the lock.
     *
     * @return array<string, list<string>>
     */
    private function validate(CreateBookingRequestData $data, ?string &$fullName): array
    {
        $errors = [];

        if (! $data->consent) {
            $errors['consent'] = ['Please agree to the cancellation policy to continue.'];
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $data->date) !== 1
            || CarbonImmutable::createFromFormat('!Y-m-d', $data->date)?->format('Y-m-d') !== $data->date) {
            $errors['date'] = ['Pick a date.'];
        }

        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $data->startTime) !== 1) {
            $errors['start_time'] = ['Pick a time.'];
        }

        $key = $data->idempotencyKey;

        if (strlen($key) < 8 || strlen($key) > 128) {
            $errors['idempotency_key'] = ['Please reload the page and try again.'];
        }

        $portal = $data->source === BookingRequestSource::PatientPortal;

        if ($data->patientType === BookingPatientType::Returning) {
            if ($portal && ($data->patientId === null || $data->patientId < 1)) {
                $errors['patient_id'] = ['Pick the patient to book for.'];
            }

            if (! $portal && $data->bookingCodeFingerprint === null && BookingCodeInput::normalize((string) $data->bookingCode) === '') {
                $errors['booking_code'] = ['Enter your booking code.'];
            }
        } else {
            if ($data->patientId !== null || $data->bookingCode !== null || $data->bookingCodeFingerprint !== null) {
                $errors['patient_id'] = ['A new patient does not pick an existing file.'];
            }

            $fullName = BookingPatientName::clean($data->fullName);

            if ($fullName === null) {
                $errors['full_name'] = ['Enter the patient\'s full name, 2 to 100 letters.'];
            }
        }

        return $errors;
    }
}
