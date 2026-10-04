<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Enums\AppointmentSource;
use App\Domains\Appointments\Enums\AppointmentStatusSource;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\AcceptBookingRequestResult as R;
use App\Domains\Booking\Enums\BookingAcceptResolution as Choice;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

function accept(BookingRequest $request, Choice $choice = Choice::Auto, ?string $relationship = null, ?string $name = null): R
{
    return app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id, $choice, $relationship, $name));
}

// ─── New patient, no phone owner (step 4.3) ────────────────────────────────

it('accepts a new patient with no phone owner and creates the patient from name and phone only', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location, '71 123 456', 'Rami Khoury');

    $result = accept($request);

    expect($result->status)->toBe(R::ACCEPTED);

    $request->refresh();
    $patient = Patient::query()->sole();
    $user = User::query()->findOrFail($patient->user_id);
    $appointment = AppointmentSchedule::query()->sole();

    expect($request->status)->toBe(BookingRequestStatus::Accepted)
        ->and($request->decided_by)->toBe($therapist->id)
        ->and($request->decided_at)->not->toBeNull()
        ->and($request->patient_id)->toBe($patient->id)
        ->and($request->appointment_schedule_id)->toBe($appointment->id)
        ->and($request->confirmed_directly)->toBeFalse()
        ->and($patient->therapist_id)->toBe($therapist->id)
        ->and($patient->is_clinic_patient)->toBeTrue()
        ->and($patient->is_private_patient)->toBeFalse()
        ->and($user->first_name)->toBe('Rami')
        ->and($user->last_name)->toBe('Khoury')
        ->and($user->phone)->toBe('+96171123456')
        ->and($user->date_of_birth)->toBeNull()
        ->and($user->gender)->toBeNull()
        ->and($user->email)->toBeNull()
        ->and($appointment->source)->toBe(AppointmentSource::OnlineBooking)
        ->and($appointment->patient_id)->toBe($patient->id)
        ->and($appointment->duration)->toBe(60)
        ->and($appointment->therapist_location_id)->toBe($location->id);
});

it('records the therapist as actor of an accepted appointment and audits the accept', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    accept($request);

    $event = DB::table('appointment_status_events')->where('appointment_schedule_id', AppointmentSchedule::query()->value('id'))->orderBy('id')->first();
    $log = AuditLog::query()->where('action', 'booking_request.accepted')->sole();

    expect($event->source)->toBe(AppointmentStatusSource::Therapist->value)
        ->and($event->actor_id)->toBe($therapist->id)
        ->and($log->user_id)->toBe($therapist->id)
        ->and($log->actor_type)->toBe(AuditActorType::Therapist)
        ->and($log->entity_id)->toBe($request->id)
        ->and(json_encode($log->new_values))->not->toContain('+961')->not->toContain('Rami');
});

it('handles a single word name', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location, '71 123 456', 'Madonna');

    expect(accept($request)->status)->toBe(R::ACCEPTED)
        ->and(User::query()->findOrFail(Patient::query()->sole()->user_id)->first_name)->toBe('Madonna');
});

it('keeps the accepted appointment in the calendar and fills the time: a new request for it is refused', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    // An unverified pending request takes no place: a second one for the same time is fine (edge 52).
    createRequestPhone($therapist, '71 222 333');
    $second = createRequestSubmit($therapist, $location);
    expect($second->status)->toBe('pending');

    accept($request);

    // The appointment fills capacity 1: the second request now shows as a conflict and can only be rejected.
    createRequestPhone($therapist, '71 444 555');
    expect(createRequestSubmit($therapist, $location)->status)->toBe('slot_unavailable')
        ->and(AppointmentSchedule::query()->count())->toBe(1)
        ->and(app(App\Domains\Booking\Services\BookingRequestSheetService::class)->conflictFor($second->request->refresh()))->toBe('slot');
});

// ─── Phone owner (step 4.2) ────────────────────────────────────────────────

it('requires a choice when the phone belongs to an existing user and creates nothing without it', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $owner = User::factory()->patient()->create(['first_name' => 'Nada', 'last_name' => 'Fares', 'phone' => '+96171123456']);
    $request = acceptPending($therapist, $location, '71 123 456', 'Karim Fares');

    $result = accept($request);

    expect($result->status)->toBe(R::CHOICE_REQUIRED)
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Pending)
        ->and($request->phone_owner_user_id)->toBe($owner->id)
        ->and(Patient::query()->count())->toBe(0)
        ->and(AppointmentSchedule::query()->count())->toBe(0);
});

it('links an existing user to this therapist without touching the user row', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $owner = User::factory()->patient()->create(['first_name' => 'Nada', 'last_name' => 'Fares', 'phone' => '+96171123456']);
    $before = DB::table('users')->where('id', $owner->id)->first();
    $request = acceptPending($therapist, $location, '71 123 456', 'Karim Fares');

    $result = accept($request, Choice::LinkExisting);

    $patient = Patient::query()->sole();

    expect($result->status)->toBe(R::ACCEPTED)
        ->and($patient->user_id)->toBe($owner->id)
        ->and($patient->therapist_id)->toBe($therapist->id)
        ->and(DB::table('users')->where('id', $owner->id)->first())->toEqual($before)
        ->and(User::query()->count())->toBe(2)
        ->and($request->refresh()->patient_id)->toBe($patient->id);
});

it('restores a previously unlinked patient row when linking an existing user', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $old = createRequestPatient($therapist, '71 123 456', 'Nada', 'Fares');
    $old->delete();
    $request = acceptPending($therapist, $location, '71 123 456', 'Someone New');

    accept($request, Choice::LinkExisting);

    expect(Patient::query()->count())->toBe(1)
        ->and(Patient::query()->sole()->id)->toBe($old->id)
        ->and($request->refresh()->patient_id)->toBe($old->id);
});

it('creates a dependent with no phone of their own linked to the owner as guardian', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $owner = User::factory()->patient()->create(['first_name' => 'Nada', 'last_name' => 'Fares', 'phone' => '+96171123456']);
    $request = acceptPending($therapist, $location, '71 123 456', 'Karim Fares');

    $result = accept($request, Choice::CreateDependent, 'mother');

    $patient = Patient::query()->sole();
    $child = User::query()->findOrFail($patient->user_id);
    $link = GuardianPatient::query()->sole();

    expect($result->status)->toBe(R::ACCEPTED)
        ->and($child->id)->not->toBe($owner->id)
        ->and($child->first_name)->toBe('Karim')
        ->and($child->phone)->toBeNull()
        ->and($link->guardian_user_id)->toBe($owner->id)
        ->and($link->patient_id)->toBe($patient->id)
        ->and($link->relationship)->toBe('mother')
        ->and($link->revoked_at)->toBeNull()
        ->and(User::query()->where('phone_normalized', '71123456')->count())->toBe(1);
});

it('refuses a dependent without a relationship and creates nothing', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    User::factory()->patient()->create(['phone' => '+96171123456']);
    $request = acceptPending($therapist, $location, '71 123 456', 'Karim Fares');

    $result = accept($request, Choice::CreateDependent, '  ');

    expect($result->status)->toBe(R::INVALID_INPUT)
        ->and(Patient::query()->count())->toBe(0)
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Pending);
});

// ─── Returning patients (step 4.1, edge 35) ────────────────────────────────

it('accepts a returning fallback request on the existing file without creating a patient', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');
    $created = createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'fileNumber' => $patient->file_no, 'fullName' => null]);
    // A direct confirm happened. Make a request that went pending instead by deleting then restoring.
    expect($created->status)->toBe('confirmed');

    $pending = BookingRequest::factory()->returning($patient->id)->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => $location->id,
        'phone_e164' => '+96171123456', 'phone_hash' => app(App\Domains\Booking\Services\BookingPhoneService::class)->parse('71 123 456')->hash,
        'date' => '2026-11-06', 'start_time' => '10:00:00', 'full_name' => null, 'duration_min' => 45,
        'status' => 'pending', 'expires_at' => now()->addHours(10),
    ]);

    $result = accept($pending);

    expect($result->status)->toBe(R::ACCEPTED)
        ->and(Patient::query()->count())->toBe(1)
        ->and($pending->refresh()->patient_id)->toBe($patient->id);
});

it('blocks accept when the chosen patient was soft deleted and offers a way on (edge 35)', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    $pending = BookingRequest::factory()->returning($patient->id)->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => $location->id,
        'phone_e164' => '+96171123456', 'phone_hash' => str_repeat('a', 64),
        'date' => '2026-11-06', 'start_time' => '10:00:00', 'full_name' => null, 'duration_min' => 45,
        'status' => 'pending', 'expires_at' => now()->addHours(10),
    ]);
    $patient->delete();

    $blocked = accept($pending);

    expect($blocked->status)->toBe(R::PATIENT_UNRESOLVABLE)
        ->and($pending->refresh()->status)->toBe(BookingRequestStatus::Pending)
        ->and(AppointmentSchedule::query()->count())->toBe(0);

    // Linking the phone owner restores the file, with a name the request never had.
    $viaLink = accept($pending, Choice::LinkExisting, null, 'Rami Khoury');

    expect($viaLink->status)->toBe(R::ACCEPTED)
        ->and(Patient::query()->sole()->id)->toBe($patient->id)
        ->and($pending->refresh()->patient_id)->toBe($patient->id);
});

// ─── Plan limit (edge 36) and slot (edge 3, 4) ─────────────────────────────

it('stops at the plan patient limit, creates nothing and leaves the request pending (edge 36)', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $therapist->therapistProfile->update(['max_patients' => 1]);
    createRequestPatient($therapist, '71 777 777', 'Existing', 'Patient');
    $request = acceptPending($therapist, $location, '71 123 456', 'Rami Khoury');

    $result = accept($request);

    expect($result->status)->toBe(R::PLAN_LIMIT)
        ->and($result->message)->toBe("You've reached your plan's patient limit. Upgrade or reject this request.")
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Pending)
        ->and(Patient::query()->count())->toBe(1)
        ->and(User::query()->where('phone_normalized', '71123456')->count())->toBe(0)
        ->and(AppointmentSchedule::query()->count())->toBe(0);
});

it('refuses a slot that filled since the request, creates no patient and keeps the request pending (edge 3)', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');

    $result = accept($request);

    expect($result->status)->toBe(R::SLOT_FULL)
        ->and($result->message)->toBe('This time is now full.')
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Pending)
        ->and(Patient::query()->count())->toBe(0);
});

it('ignores the request own hold when it re-checks the slot', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    expect(accept($request)->status)->toBe(R::ACCEPTED);
});

it('accepts a request whose slot is now inside the minimum notice', function (): void {
    [$therapist, [$location]] = acceptSetUp(['min_notice_hours' => 3, 'response_window_hours' => 72]);
    $request = acceptPending($therapist, $location);

    // Two hours before the slot: the notice rule would now close it for a new booking.
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 4)->setTime(8, 0));

    expect(accept($request)->status)->toBe(R::ACCEPTED);
});

it('refuses to accept once the hold ran out or the slot started (edge 4)', function (): void {
    [$therapist, [$location]] = acceptSetUp(['response_window_hours' => 2]);
    $request = acceptPending($therapist, $location);

    $this->travel(3)->hours();

    expect(accept($request)->status)->toBe(R::EXPIRED)
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Pending)
        ->and(Patient::query()->count())->toBe(0);
});

// ─── Handled twice, other therapist, authorization ─────────────────────────

it('answers "already handled" on a second accept in another tab (edge 5)', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    $first = accept($request);
    $second = accept($request);

    expect($first->status)->toBe(R::ACCEPTED)
        ->and($second->status)->toBe(R::ALREADY_HANDLED)
        ->and($second->message)->toBe('This request was already handled.')
        ->and(AppointmentSchedule::query()->count())->toBe(1)
        ->and(Patient::query()->count())->toBe(1);
});

it('does not accept a rejected request', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    $request->update(['status' => 'rejected']);

    expect(accept($request)->status)->toBe(R::ALREADY_HANDLED)->and(AppointmentSchedule::query()->count())->toBe(0);
});

it('gives another therapist the same answer as a missing request and changes nothing', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    [$other] = availabilityScenario();
    $this->actingAs($other);

    expect(accept($request)->status)->toBe(R::ALREADY_HANDLED)
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Pending)
        ->and(AppointmentSchedule::query()->count())->toBe(0);
});

it('requires a signed in physiotherapist', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    auth()->logout();

    expect(fn () => accept($request))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
});

it('serialises accept with a submit on the same lock (the lock is held through the confirm)', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    $held = null;

    DB::listen(function ($query) use (&$held): void {
        if (str_contains($query->sql, 'pg_advisory_xact_lock')) {
            $held = ($held ?? 0) + 1;
        }
    });

    accept($request);

    expect($held)->toBeGreaterThanOrEqual(1);
});

// ─── Policy ────────────────────────────────────────────────────────────────

it('lets a therapist decide only on their own requests', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    [$other] = availabilityScenario();
    $patientUser = User::factory()->patient()->create();

    expect($therapist->can('viewAny', BookingRequest::class))->toBeTrue()
        ->and($therapist->can('view', $request))->toBeTrue()
        ->and($therapist->can('decide', $request))->toBeTrue()
        ->and($other->can('view', $request))->toBeFalse()
        ->and($other->can('decide', $request))->toBeFalse()
        ->and($patientUser->can('viewAny', BookingRequest::class))->toBeFalse()
        ->and($patientUser->can('decide', $request))->toBeFalse()
        ->and($therapist->can('delete', $request))->toBeFalse()
        ->and($therapist->can('create', BookingRequest::class))->toBeFalse();
});
