<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Security\Actions\VerifyTurnstileTokenAction;
use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Booking\DTO\BookingConfirmationInput;
use App\Domains\Booking\DTO\BookingConfirmationResult;
use App\Domains\Booking\DTO\CreateBookingRequestData;
use App\Domains\Booking\DTO\CreateBookingRequestResult;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestSource;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Events\BookingConfirmedDirectly;
use App\Domains\Booking\Events\BookingLinkPaused;
use App\Domains\Booking\Events\BookingRequestCreated;
use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Interface\IBlocklistRepository;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\ILocationSettingsRepository;
use App\Domains\Booking\Interface\IStrikeRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Interface\Services\IBookingConfirmationService;
use App\Domains\Booking\Interface\Services\IBookingLockService;
use App\Domains\Booking\Interface\Services\IReturningPatientMatcher;
use App\Domains\Booking\Interface\Services\IVerifiedPhoneResolver;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Services\BookingOpenGate;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Services\BookingTokenService;
use App\Domains\Booking\Support\BookingIntake;
use App\Domains\Booking\Support\BookingPhone;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Booking\Support\VerifiedPhone;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * "Send request" on the review screen (spec 7.2 steps 7 and 8, 11.1, 11.2, 15.3).
 *
 * Before the transaction: honeypot, Turnstile, input shape, submit rate limit.
 * Abusive traffic never queues on the lock.
 *
 * Inside one transaction, the therapist lock is the first statement. Everything
 * that decides the outcome runs after it: the open gate, location, verified
 * session, blocklist and strikes, idempotency replay, the route, the limits and
 * the slot. The commit releases the lock. This class holds no availability rule
 * of its own: IAvailabilityService is the one engine.
 *
 * Routes: a verified returning patient who picked a file reachable from the
 * phone is confirmed directly if the slot has room. Everything else is a
 * pending request with a hold. Nothing is created when the slot is gone.
 */
final class CreateBookingRequestAction
{
    private const int LINK_PAUSE_AT = 30;

    private const int NAME_MIN_LENGTH = 2;

    public function __construct(
        private readonly VerifyTurnstileTokenAction $turnstile,
        private readonly IBookingLockService $lock,
        private readonly BookingOpenGate $gate,
        private readonly ILocationSettingsRepository $locations,
        private readonly IVerifiedPhoneResolver $verifiedPhones,
        private readonly BookingPhoneService $phones,
        private readonly IBlocklistRepository $blocklist,
        private readonly IStrikeRepository $strikes,
        private readonly IBookingRequestRepository $requests,
        private readonly IReturningPatientMatcher $matcher,
        private readonly IAvailabilityService $availability,
        private readonly IBookingConfirmationService $confirmation,
        private readonly BookingTokenService $tokens,
        private readonly IAppointmentClock $clock,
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

        if (! BookingRateLimits::attemptSubmit($ipHash)) {
            return new CreateBookingRequestResult(
                CreateBookingRequestResult::RATE_LIMITED,
                retryAfterSeconds: RateLimiter::availableIn(BookingRateLimits::submitKey($ipHash)),
            );
        }

        return DB::transaction(fn (): CreateBookingRequestResult => $this->decide($data, $fullName, $ipHash));
    }

    /**
     * The patient portal (spec 8): the viewer is signed in, so there is no bot check and no OTP. The phone is
     * the viewer's own, the patient is one of the viewer's visible patients (own file or an active guardian
     * link, ReturningPatientMatcher), always a returning patient, and the same limits, strikes, blocklist,
     * capacity lock and slot check apply as on the public link. Confirmed directly when the slot has room,
     * pending when the file cannot be confirmed.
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
            utm: null,
            intake: null,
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
                'phone' => ['Add a mobile number that works on WhatsApp to your profile to book online.'],
            ]);
        }

        $ipHash = BookingRateLimits::ipHash($data->ip);

        if (! BookingRateLimits::attemptSubmit($ipHash)) {
            return new CreateBookingRequestResult(
                CreateBookingRequestResult::RATE_LIMITED,
                retryAfterSeconds: RateLimiter::availableIn(BookingRateLimits::submitKey($ipHash)),
            );
        }

        $verified = new VerifiedPhone($portal->therapistId, $phone->hash, $phone->e164, CarbonImmutable::now()->addMinutes(30));

        return DB::transaction(fn (): CreateBookingRequestResult => $this->decide($portal, null, $ipHash, $verified));
    }

    private function decide(CreateBookingRequestData $data, ?string $fullName, string $ipHash, ?VerifiedPhone $portalPhone = null): CreateBookingRequestResult
    {
        $therapistId = $data->therapistId;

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

        $verified = $portalPhone ?? $this->verifiedPhones->resolve($therapistId);
        $phone = $verified !== null ? $this->parseVerified($verified) : null;

        if ($verified === null || $phone === null) {
            return new CreateBookingRequestResult(CreateBookingRequestResult::NOT_VERIFIED);
        }

        if ($this->blocklist->isBlocked($therapistId, $phone->hash)
            || $this->strikes->countFor($therapistId, $phone->hash) >= (int) $settings->strike_limit) {
            return new CreateBookingRequestResult(CreateBookingRequestResult::BLOCKED);
        }

        // Same patient, same key: the first answer again. Skips the limits so a second
        // submit cannot fail "1 pending per phone" against itself.
        $storedKey = hash('sha256', $therapistId.'|'.$phone->hash.'|'.$data->idempotencyKey);
        $existing = $this->requests->findByIdempotencyKey($storedKey);

        if ($existing !== null) {
            return new CreateBookingRequestResult(CreateBookingRequestResult::REPLAYED, request: $existing);
        }

        $direct = false;

        if ($data->patientType === BookingPatientType::Returning) {
            // A returning submit names a patient. One that would never have been shown
            // (another therapist's, not reachable from this phone) is refused outright;
            // one that was shown a moment ago but cannot be confirmed now goes pending.
            if (! $this->matcher->isPlausible($therapistId, $phone->comparable, (int) $data->patientId)) {
                return new CreateBookingRequestResult(CreateBookingRequestResult::INVALID_INPUT, errors: [
                    'patient_id' => ['Pick one of the files shown, or continue as a new patient.'],
                ]);
            }

            $direct = $this->matcher->isCandidate($therapistId, $phone->comparable, (int) $data->patientId);
        }

        $now = CarbonImmutable::now();

        // A direct confirm adds no pending row, so the one pending per phone limit skips it.
        if (! $direct && $this->requests->countLivePendingForPhone($therapistId, $phone->hash, $now) >= 1) {
            return new CreateBookingRequestResult(CreateBookingRequestResult::PENDING_LIMIT);
        }

        $nowLocal = $this->clock->nowFor($therapistId);

        if ($this->requests->countUpcomingOnlineForPhone($therapistId, $phone->hash, $nowLocal) >= (int) $settings->max_upcoming_per_phone) {
            return new CreateBookingRequestResult(CreateBookingRequestResult::UPCOMING_LIMIT);
        }

        if ($this->requests->countLivePendingForTherapist($therapistId, $now) >= self::LINK_PAUSE_AT) {
            DB::afterCommit(fn () => BookingLinkPaused::dispatch($therapistId));

            return new CreateBookingRequestResult(CreateBookingRequestResult::LINK_PAUSED);
        }

        $uuid = (string) Str::uuid();
        $token = $this->tokens->forRequest($uuid);
        // Only when the therapist collects intake. Anything posted otherwise is dropped, never stored.
        $intake = (bool) $settings->intake_enabled
            ? BookingIntake::sanitize($data->intake, $data->patientType === BookingPatientType::Returning)
            : null;
        $duration = $data->patientType === BookingPatientType::Returning
            ? (int) $settings->returning_duration_min
            : (int) $settings->new_duration_min;
        $ownerId = $this->phones->findPhoneOwner($phone)?->id;

        if ($direct) {
            $result = $this->confirmation->confirm(new BookingConfirmationInput(
                therapistId: $therapistId,
                therapistLocationId: $data->therapistLocationId,
                date: $data->date,
                startTime: $data->startTime,
                patientType: $data->patientType,
                patientId: (int) $data->patientId,
                durationMin: $duration,
                phoneHash: $phone->hash,
                phoneE164: $phone->e164,
                phoneOwnerUserId: $ownerId !== null ? (int) $ownerId : null,
                ipHash: $ipHash,
                storedIdempotencyKey: $storedKey,
                manageTokenHash: $this->tokens->hash($token),
                consent: $data->consent,
                requestUuid: $uuid,
                intake: $intake,
                source: $data->source,
                utm: $data->utm,
                locale: $data->locale,
            ));

            if ($result->status === BookingConfirmationResult::CONFIRMED) {
                $confirmedId = (int) $result->request->id;
                DB::afterCommit(fn () => BookingConfirmedDirectly::dispatch($confirmedId));

                return new CreateBookingRequestResult(
                    CreateBookingRequestResult::CONFIRMED,
                    request: $result->request,
                    plainToken: $token,
                    appointmentId: (int) $result->appointment?->id,
                );
            }

            if ($result->status === BookingConfirmationResult::SLOT_FULL) {
                return $this->slotUnavailable($data);
            }

            // PATIENT_UNRESOLVABLE: fall through to a pending request for the therapist (spec 11.2.4).
            // The pending route has its own slot check and its own pending limit.
            if ($this->requests->countLivePendingForPhone($therapistId, $phone->hash, $now) >= 1) {
                return new CreateBookingRequestResult(CreateBookingRequestResult::PENDING_LIMIT);
            }
        }

        $query = new SlotQueryData($therapistId, $data->therapistLocationId, $data->date, $data->patientType);

        if (! $this->availability->isSlotAvailable($query, $data->startTime)) {
            return $this->slotUnavailable($data);
        }

        return $this->createPending($data, $settings, $phone, $storedKey, $uuid, $token, $duration, $ownerId !== null ? (int) $ownerId : null, $fullName, $ipHash, $intake);
    }

    private function createPending(
        CreateBookingRequestData $data,
        BookingSettings $settings,
        BookingPhone $phone,
        string $storedKey,
        string $uuid,
        string $token,
        int $duration,
        ?int $ownerId,
        ?string $fullName,
        string $ipHash,
        ?array $intake,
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
            'patient_id' => $data->patientType === BookingPatientType::Returning ? $data->patientId : null,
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
            'locale' => $data->locale,
            'full_name' => $fullName,
            'utm' => $data->utm,
            'intake' => $intake,
            'manage_token_hash' => $this->tokens->hash($token),
            'idempotency_key' => $storedKey,
            // A naive timestamp stored in the app zone, like the engine reads it.
            'expires_at' => $expiresAt->setTimezone((string) config('app.timezone')),
            'ip_hash' => $ipHash,
        ]);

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
            ],
            entityType: 'booking_request',
            entityId: (int) $request->id,
            actorType: AuditActorType::Patient,
            withoutActor: true,
        );

        $createdId = (int) $request->id;
        DB::afterCommit(fn () => BookingRequestCreated::dispatch($createdId));

        return new CreateBookingRequestResult(CreateBookingRequestResult::PENDING, request: $request, plainToken: $token);
    }

    private function slotUnavailable(CreateBookingRequestData $data): CreateBookingRequestResult
    {
        $query = new SlotQueryData($data->therapistId, $data->therapistLocationId, $data->date, $data->patientType);

        return new CreateBookingRequestResult(
            CreateBookingRequestResult::SLOT_UNAVAILABLE,
            nextSlots: $this->availability->nextSlots($query, $data->startTime, 3),
        );
    }

    /**
     * Rebuilds the phone from the verified session and refuses a mismatch, so a
     * phone never comes from the client and a stale session cannot be reused.
     */
    private function parseVerified(VerifiedPhone $verified): ?BookingPhone
    {
        try {
            $phone = $this->phones->parse($verified->e164);
        } catch (InvalidBookingPhoneException) {
            return null;
        }

        return hash_equals($verified->phoneHash, $phone->hash) ? $phone : null;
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

        if ($data->patientType === BookingPatientType::Returning) {
            if ($data->patientId === null || $data->patientId < 1) {
                $errors['patient_id'] = ['Pick one of the files shown, or continue as a new patient.'];
            }
        } else {
            if ($data->patientId !== null) {
                $errors['patient_id'] = ['A new patient does not pick an existing file.'];
            }

            $name = trim((string) preg_replace('/\s+/u', ' ', (string) $data->fullName));
            $length = mb_strlen($name);

            if ($length < self::NAME_MIN_LENGTH || $length > 100 || preg_match('/^[\p{L}\p{M}][\p{L}\p{M} \'.\-]*$/u', $name) !== 1) {
                $errors['full_name'] = ['Enter the patient\'s full name, 2 to 100 letters.'];
            } else {
                $fullName = $name;
            }
        }

        return $errors;
    }
}
