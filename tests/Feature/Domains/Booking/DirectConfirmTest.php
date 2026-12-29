<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentSource;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentStatusSource;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

require_once __DIR__.'/Support/CreateRequestTestHelpers.php';

function directConfirm(User $therapist, $location, Patient $patient, array $overrides = []): R
{
    return createRequestSubmit($therapist, $location, array_merge([
        'patientType' => BookingPatientType::Returning,
        'bookingCode' => bookingCodeFor($patient),
        'patientId' => $patient->id,
        'fullName' => null,
    ], $overrides));
}

// ─── Edge 41: a returning patient with room is confirmed at submit ─────────

it('confirms a returning patient whose phone and file number match directly when the slot has room', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');

    $result = directConfirm($therapist, $location, $patient);

    expect($result->status)->toBe(R::CONFIRMED)
        ->and($result->plainToken)->toHaveLength(48)
        ->and($result->appointmentId)->not->toBeNull();

    $appointment = AppointmentSchedule::query()->sole();

    expect($appointment->source)->toBe(AppointmentSource::OnlineBooking)
        ->and($appointment->type)->toBe(AppointmentType::FollowUp)
        ->and($appointment->status)->toBe(AppointmentStatus::Scheduled)
        ->and($appointment->patient_id)->toBe($patient->id)
        ->and($appointment->therapist_id)->toBe($therapist->id)
        ->and($appointment->therapist_location_id)->toBe($location->id)
        ->and($appointment->duration)->toBe(45)
        ->and($appointment->date->toDateString())->toBe('2026-11-04')
        ->and(substr((string) $appointment->time, 0, 5))->toBe('10:00');

    $request = BookingRequest::query()->sole();

    expect($request->status)->toBe(BookingRequestStatus::Accepted)
        ->and($request->confirmed_directly)->toBeTrue()
        ->and($request->expires_at)->toBeNull()
        ->and($request->decided_by)->toBeNull()
        ->and($request->decided_at)->not->toBeNull()
        ->and($request->patient_id)->toBe($patient->id)
        ->and($request->appointment_schedule_id)->toBe($appointment->id)
        ->and($request->full_name)->toBeNull()
        ->and($request->patient_type)->toBe(BookingPatientType::Returning)
        ->and($request->duration_min)->toBe(45)
        ->and($request->manage_token_hash)->toBe(hash('sha256', $result->plainToken))
        ->and(BookingRequest::query()->where('status', 'pending')->count())->toBe(0);
});

it('records the system, not the therapist, as the actor of a direct confirm', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');
    $this->actingAs($therapist);

    directConfirm($therapist, $location, $patient);

    $appointment = AppointmentSchedule::query()->sole();
    $event = DB::table('appointment_status_events')->where('appointment_schedule_id', $appointment->id)->orderBy('id')->first();

    expect($event->source)->toBe(AppointmentStatusSource::System->value)
        ->and($event->actor_id)->toBeNull();

    $set = AuditLog::query()->where('action', 'appointment.location_type.set')->sole();
    $confirmed = AuditLog::query()->where('action', 'booking_request.confirmed_direct')->sole();

    expect($set->user_id)->toBeNull()->and($set->actor_type)->toBe(AuditActorType::System)
        ->and($confirmed->user_id)->toBeNull()
        ->and($confirmed->actor_type)->toBe(AuditActorType::System)
        ->and($confirmed->entity_type)->toBe('booking_request')
        ->and($confirmed->new_values['appointment_schedule_id'])->toBe($appointment->id)
        ->and($confirmed->new_values['consent'])->toBeTrue()
        ->and($confirmed->new_values['verification'])->toBe('booking_code')
        ->and(json_encode($confirmed->new_values))->not->toContain('+961')
        ->and(json_encode($confirmed->new_values))->not->toContain((string) Patient::query()->sole()->file_no)
        ->and(json_encode($confirmed->new_values))->not->toContain((string) bookingCodeFor(Patient::query()->sole()));
});

it('confirms a guardian linked dependent for the phone owner', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $parent = createRequestPatient($therapist, '71 123 456');
    $child = createRequestDependent($therapist, $parent);
    createRequestPhone($therapist, '71 123 456');

    expect(directConfirm($therapist, $location, $child)->status)->toBe(R::CONFIRMED)
        ->and(AppointmentSchedule::query()->sole()->patient_id)->toBe($child->id);
});

it('shows the confirmed appointment as an online booking so the badge can render', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');

    directConfirm($therapist, $location, $patient);

    expect(AppointmentSchedule::query()->where('source', 'online_booking')->count())->toBe(1);
});

it('keeps the online booking source when the therapist edits the appointment (edge 47)', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');
    directConfirm($therapist, $location, $patient);
    $appointment = AppointmentSchedule::query()->sole();

    app(AppointmentService::class)->update(new UpdateAppointmentData(
        appointmentId: $appointment->id,
        patientId: $patient->id,
        guestPatientName: null,
        date: '2026-11-05',
        time: '11:00',
        duration: 45,
        type: AppointmentType::FollowUp,
        injuryId: null,
        notes: 'moved',
        locationType: AppointmentLocationType::Clinic,
        therapistLocationId: $location->id,
        updatePatient: true,
    ), $therapist->id);

    $appointment->refresh();

    expect($appointment->source)->toBe(AppointmentSource::OnlineBooking)
        ->and($appointment->date->toDateString())->toBe('2026-11-05');
});

// ─── Edge 42 and 45: a full slot creates nothing ───────────────────────────

it('creates nothing when the slot is full and offers the next three slots', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');

    $result = directConfirm($therapist, $location, $patient);

    expect($result->status)->toBe(R::SLOT_UNAVAILABLE)
        ->and($result->nextSlots)->toHaveCount(3)
        ->and(AppointmentSchedule::query()->count())->toBe(1)
        ->and(BookingRequest::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'booking_request.confirmed_direct')->count())->toBe(0);
});

it('lets two returning patients fill capacity 1 one after the other (edge 45)', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $a = createRequestPatient($therapist, '71 111 111', 'Karim', 'Saad');
    $b = createRequestPatient($therapist, '71 222 222', 'Dina', 'Haddad');

    createRequestPhone($therapist, '71 111 111');
    $first = directConfirm($therapist, $location, $a);
    createRequestPhone($therapist, '71 222 222');
    $second = directConfirm($therapist, $location, $b);

    expect($first->status)->toBe(R::CONFIRMED)
        ->and($second->status)->toBe(R::SLOT_UNAVAILABLE)
        ->and(AppointmentSchedule::query()->count())->toBe(1);
});

it('ignores an unverified pending request when a returning patient wants the same place (decision 1)', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 111 111');
    createRequestPhone($therapist, '71 999 999');
    expect(createRequestSubmit($therapist, $location)->request->phone_verified)->toBeFalse();

    createRequestPhone($therapist, '71 111 111');

    expect(directConfirm($therapist, $location, $patient)->status)->toBe(R::CONFIRMED);
});

it('counts a pending request whose phone passed a code as a hold when codes are on (spec 7.4)', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    config()->set('booking.otp_enabled', true);
    $patient = createRequestPatient($therapist, '71 111 111');
    createRequestPhone($therapist, '71 999 999', otpVerified: true);
    expect(createRequestSubmit($therapist, $location)->request->phone_verified)->toBeTrue();

    createRequestPhone($therapist, '71 111 111');

    expect(directConfirm($therapist, $location, $patient)->status)->toBe(R::SLOT_UNAVAILABLE);
});

// ─── Routing: who is never confirmed directly ──────────────────────────────

it('creates nothing and counts a failed match when the file was soft deleted after the details step (edge 43)', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    $phone = createRequestPhone($therapist, '71 123 456');
    $patient->delete();

    $result = directConfirm($therapist, $location, $patient);

    expect($result->status)->toBe(R::FILE_NOT_FOUND)
        ->and(BookingRequest::query()->count())->toBe(0)
        ->and(AppointmentSchedule::query()->count())->toBe(0)
        ->and(RateLimiter::attempts(BookingRateLimits::fileMatchPhoneKey($phone->hash)))->toBe(1);
});

it('answers the same for every reason a file does not match, and creates nothing (edges 44, 48, 49)', function (string $case): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = match ($case) {
        'another therapist' => createRequestPatient(availabilityScenario()[0], '71 123 456'),
        'not reachable from the phone' => createRequestPatient($therapist, '71 777 777', 'Nour', 'Aziz'),
        'phone without an account' => createRequestPatient($therapist, '71 777 777'),
        'revoked guardian link' => createRequestDependent($therapist, createRequestPatient($therapist, '71 123 456')),
    };

    if ($case === 'revoked guardian link') {
        GuardianPatient::query()->update(['revoked_at' => now()]);
    }

    createRequestPhone($therapist, $case === 'phone without an account' ? '71 555 000' : '71 123 456');

    $result = directConfirm($therapist, $location, $patient);

    expect($result->status)->toBe(R::FILE_NOT_FOUND)
        ->and($result->errors)->toBe([])
        ->and(BookingRequest::query()->count())->toBe(0)
        ->and(AppointmentSchedule::query()->count())->toBe(0);
})->with(['another therapist', 'not reachable from the phone', 'phone without an account', 'revoked guardian link']);

// ─── Limits on the direct route ────────────────────────────────────────────

it('does not apply the one pending limit to a direct confirm', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [3]);
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');
    createRequestSubmit($therapist, $location, ['startTime' => '14:00']);

    expect(directConfirm($therapist, $location, $patient)->status)->toBe(R::CONFIRMED);
});

it('counts direct confirms toward the upcoming limit', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['max_upcoming_per_phone' => 2], [3]);
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');

    $statuses = [];
    foreach (['10:00', '12:00', '14:00'] as $time) {
        $statuses[] = directConfirm($therapist, $location, $patient, ['startTime' => $time])->status;
    }

    expect($statuses)->toBe([R::CONFIRMED, R::CONFIRMED, R::UPCOMING_LIMIT]);
});

it('replays a direct confirm with the same key and creates one appointment', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');

    $first = directConfirm($therapist, $location, $patient, ['idempotencyKey' => 'double-click-key']);
    $second = directConfirm($therapist, $location, $patient, ['idempotencyKey' => 'double-click-key']);

    expect($first->status)->toBe(R::CONFIRMED)
        ->and($second->status)->toBe(R::REPLAYED)
        ->and($second->request->status)->toBe(BookingRequestStatus::Accepted)
        // The same manage link again, derived from the request (A11): the patient never loses it.
        ->and($second->plainToken)->toBe($first->plainToken)
        ->and(AppointmentSchedule::query()->count())->toBe(1)
        ->and(BookingRequest::query()->count())->toBe(1);
});

it('rolls the appointment back when the request insert fails', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');

    // The idempotency key column is char(64): a key that cannot be stored fails the insert
    // after the appointment already exists inside the transaction.
    $failing = new class implements IBookingRequestRepository
    {
        public function create(array $attributes): BookingRequest
        {
            throw new RuntimeException('insert failed');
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

        public function countLivePendingForPhone(int $therapistId, string $phoneHash, CarbonImmutable $now): int
        {
            return 0;
        }

        public function countLivePendingForTherapist(int $therapistId, CarbonImmutable $now): int
        {
            return 0;
        }

        public function countUpcomingOnlineForPhone(int $therapistId, string $phoneHash, CarbonImmutable $nowLocal): int
        {
            return 0;
        }

        public function countUpcomingOnlineForPatient(int $therapistId, int $patientId, CarbonImmutable $nowLocal): int
        {
            return 0;
        }

        public function countCreatedBetween(int $therapistId, CarbonImmutable $from, CarbonImmutable $to): int
        {
            return 0;
        }

        public function countPublicLinkOutcomesBetween(int $therapistId, CarbonImmutable $from, CarbonImmutable $to): array
        {
            return ['bookings' => 0, 'waiting' => 0, 'declined' => 0];
        }
    };
    app()->instance(IBookingRequestRepository::class, $failing);

    expect(fn () => directConfirm($therapist, $location, $patient))->toThrow(RuntimeException::class)
        ->and(AppointmentSchedule::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'appointment.location_type.set')->count())->toBe(0);
});

// ─── Existing data is never modified (rule 6) ──────────────────────────────

it('does not modify the returning patient file or user', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');
    bookingCodeFor($patient);
    $patientBefore = DB::table('patients')->where('id', $patient->id)->first();
    $userBefore = DB::table('users')->where('id', $patient->user_id)->first();

    directConfirm($therapist, $location, $patient);

    expect(DB::table('patients')->where('id', $patient->id)->first())->toEqual($patientBefore)
        ->and(DB::table('users')->where('id', $patient->user_id)->first())->toEqual($userBefore)
        ->and(Patient::query()->count())->toBe(1);
});
