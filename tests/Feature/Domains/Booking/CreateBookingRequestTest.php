<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Events\BookingRequestCreated;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingStrike;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;

require_once __DIR__.'/Support/CreateRequestTestHelpers.php';

// ─── Pending route: new patients ───────────────────────────────────────────

it('creates an unverified pending request for a new patient, with codes off', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $phone = createRequestPhone($therapist);

    $result = createRequestSubmit($therapist, $location, ['utm' => ['utm_source' => 'instagram']]);

    expect($result->status)->toBe(R::PENDING)
        ->and($result->plainToken)->toHaveLength(48)
        ->and($result->appointmentId)->toBeNull();

    $request = BookingRequest::query()->sole();

    expect($request->status)->toBe(BookingRequestStatus::Pending)
        ->and($request->patient_type)->toBe(BookingPatientType::New)
        ->and($request->confirmed_directly)->toBeFalse()
        ->and($request->full_name)->toBe('Rami Khoury')
        ->and($request->patient_id)->toBeNull()
        ->and($request->duration_min)->toBe(60)
        ->and($request->timezone_snapshot)->toBe('Asia/Beirut')
        ->and($request->phone_hash)->toBe($phone->hash)
        ->and($request->phone_e164)->toBe($phone->e164)
        ->and($request->therapist_location_id)->toBe($location->id)
        ->and($request->date->toDateString())->toBe('2026-11-04')
        ->and($request->utm)->toBe(['utm_source' => 'instagram'])
        ->and($request->appointment_schedule_id)->toBeNull()
        ->and($request->phone_verified)->toBeFalse()
        ->and($request->decided_at)->toBeNull();
});

it('stores only the hash of the manage token and never the plain value', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    createRequestPhone($therapist);

    $result = createRequestSubmit($therapist, $location);
    $request = BookingRequest::query()->sole();

    expect($request->manage_token_hash)->toBe(hash('sha256', $result->plainToken))
        ->and($request->manage_token_hash)->toHaveLength(64)
        ->and(json_encode($request->getAttributes()))->not->toContain($result->plainToken);
});

it('expires a pending request at the response window when the slot is later', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['response_window_hours' => 24]);
    createRequestPhone($therapist);

    createRequestSubmit($therapist, $location);

    $expires = BookingRequest::query()->sole()->expires_at;

    expect($expires->getTimestamp())->toBe(now()->addHours(24)->getTimestamp());
});

it('expires a pending request at the slot start when that comes before the window', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['response_window_hours' => 72, 'min_notice_hours' => 0]);
    createRequestPhone($therapist);

    // Monday 10:00 Beirut now, slot Monday 12:00 Beirut.
    createRequestSubmit($therapist, $location, ['date' => '2026-11-02', 'startTime' => '12:00']);

    $expires = BookingRequest::query()->sole()->expires_at;

    expect($expires->getTimestamp())->toBe(now()->addHours(2)->getTimestamp());
});

it('lets several new patients ask for the same time: unverified requests take no place (edge 52)', function (): void {
    [$therapist, [$location]] = createRequestSetUp();

    $statuses = [];
    foreach (['71 100 001', '71 100 002', '71 100 003'] as $phone) {
        createRequestPhone($therapist, $phone);
        $statuses[] = createRequestSubmit($therapist, $location)->status;
    }

    expect($statuses)->toBe([R::PENDING, R::PENDING, R::PENDING])
        ->and(BookingRequest::query()->where('phone_verified', false)->count())->toBe(3);
});

it('with codes on, holds one place per verified request and fills capacity 3 with exactly three', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [3]);
    config()->set('booking.otp_enabled', true);

    $statuses = [];
    foreach (['71 100 001', '71 100 002', '71 100 003', '71 100 004'] as $phone) {
        createRequestPhone($therapist, $phone, otpVerified: true);
        $statuses[] = createRequestSubmit($therapist, $location)->status;
    }

    expect($statuses)->toBe([R::PENDING, R::PENDING, R::PENDING, R::SLOT_UNAVAILABLE])
        ->and(BookingRequest::query()->where('phone_verified', true)->count())->toBe(3);
});

it('with codes on, refuses a new patient whose phone did not pass a code', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    config()->set('booking.otp_enabled', true);
    createRequestPhone($therapist, '71 123 456');

    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::NOT_VERIFIED)
        ->and(BookingRequest::query()->count())->toBe(0);
});

it('with codes on, releases the hold when the request leaves pending', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    config()->set('booking.otp_enabled', true);
    createRequestPhone($therapist, '71 123 456', otpVerified: true);
    createRequestSubmit($therapist, $location);

    createRequestPhone($therapist, '71 222 333', otpVerified: true);
    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::SLOT_UNAVAILABLE);

    BookingRequest::query()->sole()->update(['status' => BookingRequestStatus::Rejected->value]);

    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::PENDING);
});

it('treats a tampered time, an off grid time and a time outside hours as the same unavailable slot', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    createRequestPhone($therapist);

    foreach (['10:07', '06:00', '23:30', '10:60'] as $time) {
        expect(createRequestSubmit($therapist, $location, ['startTime' => $time])->status)
            ->toBeIn([R::SLOT_UNAVAILABLE, R::INVALID_INPUT]);
    }

    expect(BookingRequest::query()->count())->toBe(0);
});

it('refuses a slot inside a block and a slot that does not meet the notice', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['min_notice_hours' => 3]);
    createRequestPhone($therapist);

    // Monday 11:00 is one hour from now, notice is three hours.
    expect(createRequestSubmit($therapist, $location, ['date' => '2026-11-02', 'startTime' => '11:00'])->status)->toBe(R::SLOT_UNAVAILABLE);

    App\Domains\Booking\Models\BookingBlock::factory()->create([
        'therapist_id' => $therapist->id,
        'therapist_location_id' => null,
        'start_date' => '2026-11-04',
        'end_date' => '2026-11-04',
        'start_time' => null,
        'end_time' => null,
    ]);

    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::SLOT_UNAVAILABLE)
        ->and(BookingRequest::query()->count())->toBe(0);
});

it('refuses a slot that overlaps the therapist at another location', function (): void {
    [$therapist, [$a, $b]] = createRequestSetUp(capacities: [1, 1]);
    createRequestPhone($therapist);
    availabilityAppointment($therapist, $a, '2026-11-04', '10:00');

    expect(createRequestSubmit($therapist, $b)->status)->toBe(R::SLOT_UNAVAILABLE);
});

// ─── Closed, verification, blocking ────────────────────────────────────────

it('answers CLOSED for every reason the page is closed', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    createRequestPhone($therapist);
    $other = availabilityScenario();
    $foreign = $other[2][0];

    $deleted = App\Domains\Therapists\Models\TherapistLocation::factory()->create(['therapist_profile_id' => $therapist->therapistProfile->id]);
    App\Domains\Booking\Models\BookingLocationSettings::factory()->create(['therapist_id' => $therapist->id, 'therapist_location_id' => $deleted->id, 'offered' => true]);
    $deleted->delete();

    $notOffered = App\Domains\Therapists\Models\TherapistLocation::factory()->create(['therapist_profile_id' => $therapist->therapistProfile->id]);
    App\Domains\Booking\Models\BookingLocationSettings::factory()->create(['therapist_id' => $therapist->id, 'therapist_location_id' => $notOffered->id, 'offered' => false]);

    $statuses = [
        createRequestSubmit($therapist, $foreign)->status,
        createRequestSubmit($therapist, $deleted)->status,
        createRequestSubmit($therapist, $notOffered)->status,
        createRequestSubmit($therapist, $location, ['therapistLocationId' => 999999])->status,
        createRequestSubmit($therapist, $location, ['therapistId' => 999999])->status,
    ];

    config()->set('booking.enabled', false);
    $statuses[] = createRequestSubmit($therapist, $location)->status;
    config()->set('booking.enabled', true);

    App\Domains\Booking\Models\BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => false]);
    $statuses[] = createRequestSubmit($therapist, $location)->status;

    expect(array_unique($statuses))->toBe([R::CLOSED])
        ->and(BookingRequest::query()->count())->toBe(0);
});

it('answers NOT_VERIFIED without a phone from the details step for this therapist', function (): void {
    [$therapist, [$location]] = createRequestSetUp();

    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::NOT_VERIFIED);

    // A phone given on another therapist's link only.
    [$other] = availabilityScenario();
    createRequestPhone($other);
    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::NOT_VERIFIED)
        ->and(BookingRequest::query()->count())->toBe(0);
});

it('rejects a session whose stored hash does not match its phone', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    createRequestPhone($therapist);
    session()->put('booking.flow.'.$therapist->id.'.phone.hash', str_repeat('a', 64));

    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::NOT_VERIFIED);
});

it('answers BLOCKED at the strike limit', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['strike_limit' => 2]);
    $phone = createRequestPhone($therapist);

    foreach ([1, 2] as $i) {
        $appointment = availabilityAppointment($therapist, $location, '2026-10-0'.$i, '10:00');
        BookingStrike::query()->create(['therapist_id' => $therapist->id, 'phone_hash' => $phone->hash, 'appointment_schedule_id' => $appointment->id]);
    }
    $struck = createRequestSubmit($therapist, $location);

    expect($struck->status)->toBe(R::BLOCKED)
        ->and(BookingRequest::query()->count())->toBe(0);
});

it('does not block a phone below the strike limit', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['strike_limit' => 2]);
    $phone = createRequestPhone($therapist);
    $appointment = availabilityAppointment($therapist, $location, '2026-10-01', '10:00');
    BookingStrike::query()->create(['therapist_id' => $therapist->id, 'phone_hash' => $phone->hash, 'appointment_schedule_id' => $appointment->id]);

    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::PENDING);
});

// ─── Idempotency ───────────────────────────────────────────────────────────

it('replays the same idempotency key and creates nothing twice', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    createRequestPhone($therapist);

    $first = createRequestSubmit($therapist, $location, ['idempotencyKey' => 'review-screen-key-1']);
    $second = createRequestSubmit($therapist, $location, ['idempotencyKey' => 'review-screen-key-1']);

    expect($first->status)->toBe(R::PENDING)
        ->and($second->status)->toBe(R::REPLAYED)
        // The same manage link again, derived from the request (A11).
        ->and($second->plainToken)->toBe($first->plainToken)
        ->and($second->request->id)->toBe($first->request->id)
        ->and(BookingRequest::query()->count())->toBe(1);
});

it('does not let the same client key collide across phones', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [2]);
    createRequestPhone($therapist, '71 111 111');
    createRequestSubmit($therapist, $location, ['idempotencyKey' => 'shared-key-0001']);

    createRequestPhone($therapist, '71 222 222');
    $other = createRequestSubmit($therapist, $location, ['idempotencyKey' => 'shared-key-0001']);

    expect($other->status)->toBe(R::PENDING)
        ->and(BookingRequest::query()->count())->toBe(2);
});

it('stores the idempotency key as a hash, not the client value', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    createRequestPhone($therapist);
    createRequestSubmit($therapist, $location, ['idempotencyKey' => 'plain-client-key']);

    expect(BookingRequest::query()->sole()->idempotency_key)->toHaveLength(64)->not->toContain('plain-client-key');
});

// ─── Limits ────────────────────────────────────────────────────────────────

it('allows one pending request per phone and therapist, and answers a second one as sent without creating it', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [3]);
    createRequestPhone($therapist);

    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::PENDING)
        ->and(createRequestSubmit($therapist, $location, ['startTime' => '14:00'])->status)->toBe(R::ALREADY_PENDING)
        ->and(BookingRequest::query()->count())->toBe(1);
});

it('does not count an expired pending request against the per phone limit', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [3]);
    $phone = createRequestPhone($therapist);
    BookingRequest::factory()->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => $location->id, 'phone_hash' => $phone->hash,
        'status' => BookingRequestStatus::Pending->value, 'expires_at' => now()->subMinute(),
        'date' => '2026-11-10',
    ]);

    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::PENDING);
});

it('stops at the upcoming online appointment limit and counts accepted requests only', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['max_upcoming_per_phone' => 2], [3]);
    $phone = createRequestPhone($therapist);

    foreach (['2026-11-10', '2026-11-11'] as $date) {
        $appointment = availabilityAppointment($therapist, $location, $date, '10:00', 45, ['source' => 'online_booking']);
        BookingRequest::factory()->accepted($appointment->id)->create([
            'therapist_id' => $therapist->id, 'therapist_location_id' => $location->id, 'phone_hash' => $phone->hash,
            'date' => $date, 'expires_at' => null,
        ]);
    }

    // An unproven new patient phone hears the blocked number answer, never the limit (spec 15.4 item 1).
    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::BLOCKED);

    // A manual appointment of the same person does not count, a past or cancelled one neither.
    AppointmentSchedule::query()->where('date', '2026-11-11')->update(['status' => 'cancelled']);

    expect(createRequestSubmit($therapist, $location, ['idempotencyKey' => 'another-key-0002'])->status)->toBe(R::PENDING);
});

it('pauses the link at thirty live pending requests', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [10]);
    createRequestPhone($therapist);

    BookingRequest::factory()->count(29)->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => $location->id,
        'status' => BookingRequestStatus::Pending->value, 'expires_at' => now()->addHours(5), 'date' => '2026-11-20',
    ]);
    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::PENDING);

    createRequestPhone($therapist, '71 999 888');
    expect(createRequestSubmit($therapist, $location, ['startTime' => '15:00'])->status)->toBe(R::LINK_PAUSED);
});

it('does not count expired pending rows toward the link pause', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [10]);
    createRequestPhone($therapist);

    BookingRequest::factory()->count(30)->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => $location->id,
        'status' => BookingRequestStatus::Pending->value, 'expires_at' => now()->subHour(), 'date' => '2026-11-20',
    ]);

    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::PENDING);
});

it('does not spend any submit limit on an invalid form', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    createRequestPhone($therapist);

    for ($i = 0; $i < 8; $i++) {
        createRequestSubmit($therapist, $location, ['consent' => false]);
    }

    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::PENDING);
});

it('fails the bot check without creating anything', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    createRequestPhone($therapist);

    expect(createRequestSubmit($therapist, $location, ['turnstileToken' => ''])->status)->toBe(R::TURNSTILE_FAILED)
        ->and(BookingRequest::query()->count())->toBe(0);
});

it('answers a filled honeypot like a bot target and creates nothing', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    createRequestPhone($therapist);

    $result = createRequestSubmit($therapist, $location, ['honeypot' => 'http://spam.example']);

    expect($result->status)->toBe(R::HONEYPOT)
        ->and($result->request)->toBeNull()
        ->and(BookingRequest::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'like', 'booking_request.%')->count())->toBe(0);
});

// ─── Input rules ───────────────────────────────────────────────────────────

it('refuses invalid input and creates nothing', function (array $overrides, string $field): void {
    [$therapist, [$location]] = createRequestSetUp();
    createRequestPhone($therapist);

    $result = createRequestSubmit($therapist, $location, $overrides);

    expect($result->status)->toBe(R::INVALID_INPUT)
        ->and($result->errors)->toHaveKey($field)
        ->and(BookingRequest::query()->count())->toBe(0);
})->with([
    'no consent' => [['consent' => false], 'consent'],
    'name too short' => [['fullName' => 'A'], 'full_name'],
    'name missing' => [['fullName' => null], 'full_name'],
    'name with digits' => [['fullName' => 'Rami 123'], 'full_name'],
    'name too long' => [['fullName' => str_repeat('a', 101)], 'full_name'],
    'bad date' => [['date' => '2026-13-45'], 'date'],
    'bad time' => [['startTime' => '10:61'], 'start_time'],
    'short idempotency key' => [['idempotencyKey' => 'x'], 'idempotency_key'],
    'returning without a file number' => [['patientType' => BookingPatientType::Returning, 'fileNumber' => null], 'file_number'],
    'returning with a blank file number' => [['patientType' => BookingPatientType::Returning, 'fileNumber' => '   '], 'file_number'],
    'new with a patient id' => [['patientType' => BookingPatientType::New, 'patientId' => 5], 'patient_id'],
    'new with a file number' => [['patientType' => BookingPatientType::New, 'fileNumber' => 'P-0001'], 'patient_id'],
]);

it('accepts Arabic names and collapses extra spaces', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    createRequestPhone($therapist);

    createRequestSubmit($therapist, $location, ['fullName' => "  أحمد   ناصر \n"]);

    expect(BookingRequest::query()->sole()->full_name)->toBe('أحمد ناصر');
});

// ─── Phone owner and enumeration ───────────────────────────────────────────

it('stores the phone owner hint and gives the same outcome with or without an owner', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [2]);

    createRequestPhone($therapist, '71 555 111');
    $without = createRequestSubmit($therapist, $location);

    $owner = User::factory()->patient()->create(['phone' => '+96171555222']);
    createRequestPhone($therapist, '71 555 222');
    $with = createRequestSubmit($therapist, $location);

    expect($with->status)->toBe($without->status)->toBe(R::PENDING)
        ->and(BookingRequest::query()->orderBy('id')->first()->phone_owner_user_id)->toBeNull()
        ->and(BookingRequest::query()->orderByDesc('id')->first()->phone_owner_user_id)->toBe($owner->id)
        ->and(array_keys((array) $with))->toBe(array_keys((array) $without));
});

it('never confirms a new patient directly when the phone owns a file at the therapist: it is saved as pending (spec 7.2)', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');

    $result = createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::New, 'fullName' => 'Someone New']);

    expect($result->status)->toBe(R::PENDING)
        ->and($result->request->confirmed_directly)->toBeFalse()
        ->and($result->request->patient_id)->toBeNull()
        ->and(BookingRequest::query()->count())->toBe(1)
        ->and(AppointmentSchedule::query()->count())->toBe(0);
});

it('gives both counter places back when the commit step fails after the request was decided', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $phone = createRequestPhone($therapist);
    $ipHash = BookingRateLimits::ipHash('198.51.100.53');

    // decide() has returned a created request; what throws is the step that runs as the transaction ends.
    Event::listen(BookingRequestCreated::class, function (): never {
        throw new RuntimeException('commit failed');
    });

    expect(fn () => createRequestSubmit($therapist, $location, ['ip' => '198.51.100.53']))->toThrow(RuntimeException::class, 'commit failed')
        ->and(RateLimiter::attempts(BookingRateLimits::createdIpKey($ipHash)))->toBe(0)
        ->and(RateLimiter::attempts(BookingRateLimits::createdPhoneKey($phone->hash)))->toBe(0)
        ->and(RateLimiter::attempts(BookingRateLimits::attemptsKey($ipHash)))->toBe(1);
});

// ─── Audit ─────────────────────────────────────────────────────────────────

it('audits the request as a patient event with no actor, even when a therapist is signed in', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    createRequestPhone($therapist);
    $this->actingAs($therapist);

    createRequestSubmit($therapist, $location);

    $log = AuditLog::query()->where('action', 'booking_request.created')->sole();
    $payload = json_encode($log->new_values);

    expect($log->user_id)->toBeNull()
        ->and($log->actor_type)->toBe(AuditActorType::Patient)
        ->and($log->entity_type)->toBe('booking_request')
        ->and($log->entity_id)->toBe(BookingRequest::query()->sole()->id)
        ->and($log->new_values['consent'])->toBeTrue()
        ->and($payload)->not->toContain('+961')->not->toContain('Rami')->not->toContain('phone');
});

it('rolls everything back when the insert fails after the lock', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $phone = createRequestPhone($therapist);

    app()->bind(App\Domains\Booking\Interface\IBookingRequestRepository::class, fn () => new class implements App\Domains\Booking\Interface\IBookingRequestRepository
    {
        public function create(array $attributes): BookingRequest
        {
            throw new RuntimeException('disk full');
        }

        public function findByIdempotencyKey(string $storedKey): ?BookingRequest
        {
            return null;
        }

        public function findById(int $id): ?BookingRequest
        {
            return null;
        }

        public function findByTokenHash(string $tokenHash): ?BookingRequest
        {
            return null;
        }

        public function findForUpdate(int $id): ?BookingRequest
        {
            return null;
        }

        public function save(BookingRequest $request): BookingRequest
        {
            return $request;
        }

        public function countLivePendingForPhone(int $therapistId, string $phoneHash, Carbon\CarbonImmutable $now): int
        {
            return 0;
        }

        public function countLivePendingForTherapist(int $therapistId, Carbon\CarbonImmutable $now): int
        {
            return 0;
        }

        public function countUpcomingOnlineForPhone(int $therapistId, string $phoneHash, Carbon\CarbonImmutable $nowLocal): int
        {
            return 0;
        }

        public function countCreatedBetween(int $therapistId, Carbon\CarbonImmutable $from, Carbon\CarbonImmutable $to): int
        {
            return 0;
        }

        public function countPublicLinkOutcomesBetween(int $therapistId, Carbon\CarbonImmutable $from, Carbon\CarbonImmutable $to): array
        {
            return ['bookings' => 0, 'waiting' => 0, 'declined' => 0];
        }
    });

    expect(fn () => createRequestSubmit($therapist, $location, ['ip' => '198.51.100.52']))->toThrow(RuntimeException::class)
        ->and(BookingRequest::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'like', 'booking_request.%')->count())->toBe(0)
        // The places in the created counters go back too.
        ->and(RateLimiter::attempts(BookingRateLimits::createdIpKey(BookingRateLimits::ipHash('198.51.100.52'))))->toBe(0)
        ->and(RateLimiter::attempts(BookingRateLimits::createdPhoneKey($phone->hash)))->toBe(0);
});
