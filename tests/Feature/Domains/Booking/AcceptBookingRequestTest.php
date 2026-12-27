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
use App\Domains\Booking\DTO\BookingAcceptOptions;
use App\Domains\Booking\Enums\BookingAcceptResolution as Choice;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingPatientResolver;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Services\BookingRequestSheetService;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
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
        ->and(app(BookingRequestSheetService::class)->conflictFor($second->request->refresh()))->toBe('slot');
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

// ─── Removed file (edge 35): never restored silently ───────────────────────

/** A returning request that went pending for $patient, the shape production writes. */
function acceptReturningPending(User $therapist, TherapistLocation $location, Patient $patient, string $phone = '71 123 456'): BookingRequest
{
    $parsed = app(BookingPhoneService::class)->parse($phone);

    return BookingRequest::factory()->returning($patient->id)->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => $location->id,
        'phone_e164' => $parsed->e164, 'phone_hash' => $parsed->hash,
        'date' => '2026-11-04', 'start_time' => '10:00:00', 'full_name' => null, 'duration_min' => 45,
        'status' => 'pending', 'expires_at' => now()->addHours(10),
    ]);
}

it('never restores the owner removed file through Link to existing: only Restore old file or Create new file is accepted', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $old = createRequestPatient($therapist, '71 123 456', 'Nada', 'Fares');
    $old->delete();
    $deletedAt = Patient::withTrashed()->findOrFail($old->id)->deleted_at;
    $request = acceptPending($therapist, $location, '71 123 456', 'Someone New');

    $options = app(BookingPatientResolver::class)->options($request);

    expect($options->situation)->toBe(BookingAcceptOptions::REMOVED_FILE)
        ->and($options->choices)->toBe([Choice::RestoreFile, Choice::CreateNew]);

    foreach ([Choice::Auto, Choice::LinkExisting, Choice::CreateDependent] as $refused) {
        expect(accept($request, $refused, 'mother')->status)->toBe(R::CHOICE_REQUIRED);
    }

    expect(Patient::query()->count())->toBe(0)
        ->and(Patient::withTrashed()->findOrFail($old->id)->deleted_at)->toEqual($deletedAt)
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Pending)
        ->and(AppointmentSchedule::query()->count())->toBe(0);
});

it('restores the removed file only when the therapist picks Restore old file, and audits it', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $old = createRequestPatient($therapist, '71 123 456', 'Nada', 'Fares');
    $old->delete();
    $request = acceptPending($therapist, $location, '71 123 456', 'Someone New');

    $result = accept($request, Choice::RestoreFile);

    expect($result->status)->toBe(R::ACCEPTED)
        ->and(Patient::query()->sole()->id)->toBe($old->id)
        ->and($request->refresh()->patient_id)->toBe($old->id)
        ->and(AppointmentSchedule::query()->sole()->patient_id)->toBe($old->id)
        ->and(AuditLog::query()->where('action', 'patient.restored')->where('entity_id', $old->id)->count())->toBe(1);
});

it('creates a brand new file for the owner next to the removed one and leaves the removed row as it was', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $old = createRequestPatient($therapist, '71 123 456', 'Nada', 'Fares');
    $old->delete();
    $before = DB::table('patients')->where('id', $old->id)->first();
    $request = acceptPending($therapist, $location, '71 123 456', 'Someone New');

    $result = accept($request, Choice::CreateNew);

    $new = Patient::query()->sole();

    expect($result->status)->toBe(R::ACCEPTED)
        ->and($new->id)->not->toBe($old->id)
        ->and($new->user_id)->toBe($old->user_id)
        ->and($new->file_no)->not->toBe($old->file_no)
        ->and(DB::table('patients')->where('id', $old->id)->first())->toEqual($before)
        ->and(Patient::withTrashed()->where('user_id', $old->user_id)->where('therapist_id', $therapist->id)->count())->toBe(2)
        ->and(User::query()->where('phone_normalized', '71123456')->count())->toBe(1)
        ->and($request->refresh()->patient_id)->toBe($new->id);
});

it('rolls the live files only unique index back to the full constraint and forward again', function (): void {
    $migration = require database_path('migrations/2026_10_31_100001_scope_patients_user_therapist_unique_to_live_rows.php');
    $definition = fn (): string => (string) DB::selectOne("select pg_get_indexdef(i.indexrelid) as def from pg_index i join pg_class c on c.oid = i.indexrelid where c.relname = 'patients_user_therapist_unique'")->def;

    expect($definition())->toContain('WHERE (deleted_at IS NULL)');

    $migration->down();
    expect($definition())->toContain('(user_id, therapist_id)')->not->toContain('WHERE');

    $migration->up();
    expect($definition())->toContain('WHERE (deleted_at IS NULL)');
});

it('still allows only one live file per person and therapist', function (): void {
    [$therapist] = acceptSetUp();
    $live = createRequestPatient($therapist, '71 123 456');

    expect(fn () => DB::table('patients')->insert([
        'user_id' => $live->user_id, 'therapist_id' => $therapist->id, 'file_no' => 'P-DUP-1', 'created_at' => now(), 'updated_at' => now(),
    ]))->toThrow(UniqueConstraintViolationException::class);
});

it('refuses Restore old file and Create new file at the plan patient limit and changes nothing (edge 36)', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $therapist->therapistProfile->update(['max_patients' => 1]);
    createRequestPatient($therapist, '71 777 777', 'Existing', 'Patient');
    $old = createRequestPatient($therapist, '71 123 456', 'Nada', 'Fares');
    $old->delete();
    $request = acceptPending($therapist, $location, '71 123 456', 'Someone New');

    $restore = accept($request, Choice::RestoreFile);
    $create = accept($request, Choice::CreateNew);

    expect($restore->status)->toBe(R::PLAN_LIMIT)
        ->and($restore->message)->toBe("You've reached your plan's patient limit. Upgrade or reject this request.")
        ->and($create->status)->toBe(R::PLAN_LIMIT)
        ->and(Patient::withTrashed()->findOrFail($old->id)->trashed())->toBeTrue()
        ->and(Patient::query()->count())->toBe(1)
        ->and(Patient::withTrashed()->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'patient.restored')->count())->toBe(0)
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Pending)
        ->and(AppointmentSchedule::query()->count())->toBe(0);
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

it('takes the relationship from the pick list only and keeps the optional note with it', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    User::factory()->patient()->create(['phone' => '+96171123456']);
    $request = acceptPending($therapist, $location, '71 123 456', 'Karim Fares');
    $dependent = fn (string $relationship, ?string $note = null): R => app(AcceptBookingRequestAction::class)->execute(
        new AcceptBookingRequestData($request->id, Choice::CreateDependent, $relationship, relationshipNote: $note),
    );

    expect($dependent('aunt')->status)->toBe(R::INVALID_INPUT)
        ->and($dependent('other', str_repeat('a', (int) config('booking.relationship_note_max_length') + 1))->status)->toBe(R::INVALID_INPUT)
        ->and(Patient::query()->count())->toBe(0)
        ->and($dependent('other', "  aunt\n")->status)->toBe(R::ACCEPTED)
        ->and(GuardianPatient::query()->sole()->relationship)->toBe('other (aunt)');
});

it('needs the name only for a choice that creates a new person', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $owner = User::factory()->patient()->create(['phone' => '+96171123456']);
    $request = acceptPending($therapist, $location, '71 123 456', 'Karim Fares');
    $request->forceFill(['full_name' => null])->save();

    expect(accept($request, Choice::CreateDependent, 'mother')->status)->toBe(R::INVALID_INPUT)
        ->and(accept($request, Choice::CreateDependent, 'mother', 'Karim Fares')->status)->toBe(R::ACCEPTED)
        ->and(User::query()->findOrFail(Patient::query()->sole()->user_id)->first_name)->toBe('Karim');

    // Link to existing books the account as it is, with no name asked.
    $other = User::factory()->patient()->create(['phone' => '+96171222333']);
    $second = acceptPending($therapist, $location, '71 222 333', 'Someone Else', ['startTime' => '11:00']);
    $second->forceFill(['full_name' => null])->save();

    expect(accept($second, Choice::LinkExisting)->status)->toBe(R::ACCEPTED)
        ->and(Patient::query()->where('user_id', $other->id)->count())->toBe(1)
        ->and(Patient::query()->where('user_id', $owner->id)->count())->toBe(0);
});

// ─── Phone owner worked out live (spec 11.1 step 4.2) ──────────────────────

it('asks for a choice when the phone owner account was made after the request was sent', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location, '71 123 456', 'Karim Fares');
    expect($request->phone_owner_user_id)->toBeNull();

    $owner = User::factory()->patient()->create(['phone' => '+96171123456']);

    expect(accept($request)->status)->toBe(R::CHOICE_REQUIRED)
        ->and(User::query()->where('phone_normalized', '71123456')->count())->toBe(1)
        ->and(accept($request, Choice::LinkExisting)->status)->toBe(R::ACCEPTED)
        ->and(Patient::query()->sole()->user_id)->toBe($owner->id);
});

it('books the child file or a new dependent when the owner is only a guardian here, and offers the guardian as patient only by choice', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $guardian = User::factory()->patient()->create(['first_name' => 'Nada', 'last_name' => 'Fares', 'phone' => '+96171123456']);
    $child = Patient::factory()->create(['user_id' => User::factory()->patient()->create(['first_name' => 'Lina', 'last_name' => 'Fares', 'phone' => null])->id, 'therapist_id' => $therapist->id]);
    GuardianPatient::factory()->create(['guardian_user_id' => $guardian->id, 'patient_id' => $child->id, 'relationship' => 'mother']);
    $stranger = createRequestPatient($therapist, '71 999 000', 'Other', 'Patient');
    $request = acceptPending($therapist, $location, '71 123 456', 'Lina Fares');

    $options = app(BookingPatientResolver::class)->options($request);

    expect($options->choices)->toBe([Choice::BookFile, Choice::CreateDependent, Choice::LinkExisting, Choice::CreateNew])
        ->and(array_column($options->files, 'id'))->toBe([$child->id])
        ->and($options->ownerIsPatientHere)->toBeFalse()
        ->and(accept($request)->status)->toBe(R::CHOICE_REQUIRED)
        ->and(app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id, Choice::BookFile, patientId: $stranger->id))->status)->toBe(R::CHOICE_REQUIRED)
        ->and(Patient::query()->where('user_id', $guardian->id)->exists())->toBeFalse();

    $result = app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id, Choice::BookFile, patientId: $child->id));

    expect($result->status)->toBe(R::ACCEPTED)
        ->and(AppointmentSchedule::query()->sole()->patient_id)->toBe($child->id)
        ->and(Patient::query()->count())->toBe(2)
        ->and(Patient::query()->where('user_id', $guardian->id)->exists())->toBeFalse();
});

it('never links a therapist or admin account and offers only a new file without that number', function (string $role): void {
    [$therapist, [$location]] = acceptSetUp();
    $staff = User::factory()->{$role}()->create(['first_name' => 'Staff', 'last_name' => 'Member', 'phone' => '+96171123456']);
    $before = DB::table('users')->where('id', $staff->id)->first();
    $request = acceptPending($therapist, $location, '71 123 456', 'Karim Fares');

    expect(app(BookingPatientResolver::class)->options($request)->choices)->toBe([Choice::CreateNew]);

    foreach ([Choice::Auto, Choice::LinkExisting, Choice::CreateDependent] as $refused) {
        expect(accept($request, $refused, 'mother')->status)->toBe(R::CHOICE_REQUIRED);
    }

    expect(Patient::query()->count())->toBe(0);

    $result = accept($request, Choice::CreateNew);
    $patient = Patient::query()->sole();
    $user = User::query()->findOrFail($patient->user_id);

    expect($result->status)->toBe(R::ACCEPTED)
        ->and($user->id)->not->toBe($staff->id)
        ->and($user->first_name)->toBe('Karim')
        ->and($user->phone)->toBeNull()
        ->and(GuardianPatient::query()->count())->toBe(0)
        ->and(DB::table('users')->where('id', $staff->id)->first())->toEqual($before)
        ->and(AppointmentSchedule::query()->sole()->patient_id)->toBe($patient->id);
})->with(['therapist', 'admin']);

// ─── Returning patients (step 4.1, edge 35) ────────────────────────────────

it('accepts a returning fallback request on the existing file without creating a patient', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');
    $created = createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'bookingCode' => bookingCodeFor($patient), 'fullName' => null]);
    // A direct confirm happened. Make a request that went pending instead by deleting then restoring.
    expect($created->status)->toBe('confirmed');

    $pending = BookingRequest::factory()->returning($patient->id)->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => $location->id,
        'phone_e164' => '+96171123456', 'phone_hash' => app(BookingPhoneService::class)->parse('71 123 456')->hash,
        'date' => '2026-11-06', 'start_time' => '10:00:00', 'full_name' => null, 'duration_min' => 45,
        'status' => 'pending', 'expires_at' => now()->addHours(10),
    ]);

    $result = accept($pending);

    expect($result->status)->toBe(R::ACCEPTED)
        ->and(Patient::query()->count())->toBe(1)
        ->and($pending->refresh()->patient_id)->toBe($patient->id);
});

it('stops a returning request whose file was removed until the therapist picks restore or a new file (edge 35)', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    $pending = acceptReturningPending($therapist, $location, $patient);
    $patient->delete();

    foreach ([Choice::Auto, Choice::LinkExisting, Choice::BookFile, Choice::CreateDependent] as $refused) {
        expect(accept($pending, $refused, 'mother', 'Rami Khoury')->status)->toBe(R::CHOICE_REQUIRED);
    }

    expect($pending->refresh()->status)->toBe(BookingRequestStatus::Pending)
        ->and(Patient::query()->count())->toBe(0)
        ->and(AppointmentSchedule::query()->count())->toBe(0);

    // No name is needed: the restored file keeps its own, and a returning request never had one.
    $restored = accept($pending, Choice::RestoreFile);

    expect($restored->status)->toBe(R::ACCEPTED)
        ->and(Patient::query()->sole()->id)->toBe($patient->id)
        ->and($pending->refresh()->patient_id)->toBe($patient->id);
});

it('refuses to restore a removed file while the same person has a live file with this therapist, and changes nothing', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    $pending = acceptReturningPending($therapist, $location, $patient);
    $patient->delete();
    DB::table('patients')->insert([
        'user_id' => $patient->user_id, 'therapist_id' => $therapist->id, 'file_no' => 'P-LIVE-1', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $live = Patient::query()->sole();

    $result = accept($pending, Choice::RestoreFile);

    expect($result->status)->toBe(R::PATIENT_UNRESOLVABLE)
        ->and($result->message)->toBe('This file can no longer be restored. Create a new file or reject the request.')
        ->and(Patient::withTrashed()->findOrFail($patient->id)->trashed())->toBeTrue()
        ->and(Patient::query()->sole()->id)->toBe($live->id)
        ->and(AuditLog::query()->where('action', 'patient.restored')->count())->toBe(0)
        ->and($pending->refresh()->status)->toBe(BookingRequestStatus::Pending)
        ->and(AppointmentSchedule::query()->count())->toBe(0)
        ->and(app(PatientService::class)->restoreForTherapist($patient->id, $therapist->id))->toBeNull()
        ->and(Patient::withTrashed()->findOrFail($patient->id)->trashed())->toBeTrue();
});

it('opens a new file for the same person on a returning request whose file was removed (edge 35)', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    $pending = acceptReturningPending($therapist, $location, $patient);
    $patient->delete();

    $result = accept($pending, Choice::CreateNew);

    $new = Patient::query()->sole();

    expect($result->status)->toBe(R::ACCEPTED)
        ->and($new->id)->not->toBe($patient->id)
        ->and($new->user_id)->toBe($patient->user_id)
        ->and(Patient::withTrashed()->findOrFail($patient->id)->trashed())->toBeTrue()
        ->and(AppointmentSchedule::query()->sole()->patient_id)->toBe($new->id);
});

it('offers restore or a new file for a removed child file, books the child and never the guardian (edge 35)', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $guardian = User::factory()->patient()->create(['first_name' => 'Nada', 'last_name' => 'Fares', 'phone' => '+96171123456']);
    $child = Patient::factory()->create(['user_id' => User::factory()->patient()->create(['first_name' => 'Lina', 'last_name' => 'Fares', 'phone' => null])->id, 'therapist_id' => $therapist->id]);
    GuardianPatient::factory()->create(['guardian_user_id' => $guardian->id, 'patient_id' => $child->id, 'relationship' => 'mother']);
    $returning = acceptReturningPending($therapist, $location, $child);
    $child->delete();

    $options = app(BookingPatientResolver::class)->options($returning);

    expect($options->situation)->toBe(BookingAcceptOptions::REMOVED_FILE)
        ->and($options->removedFile['id'])->toBe($child->id)
        ->and(accept($returning, Choice::LinkExisting)->status)->toBe(R::CHOICE_REQUIRED);

    expect(accept($returning, Choice::RestoreFile)->status)->toBe(R::ACCEPTED)
        ->and(Patient::query()->sole()->id)->toBe($child->id)
        ->and(Patient::query()->where('user_id', $guardian->id)->exists())->toBeFalse();

    // A new request on the guardian's phone while the child file is removed again: the linked child's
    // file is the one offered, and Create new file opens a new one for the child, not for the guardian.
    $child->delete();
    $request = acceptPending($therapist, $location, '71 123 456', 'Lina Fares', ['startTime' => '11:00']);
    $created = accept($request, Choice::CreateNew);
    $new = Patient::query()->sole();

    expect($created->status)->toBe(R::ACCEPTED)
        ->and($new->id)->not->toBe($child->id)
        ->and($new->user_id)->toBe($child->user_id)
        ->and(Patient::query()->where('user_id', $guardian->id)->exists())->toBeFalse();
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

    // Not swept yet: the accept closes it as expired itself, with the sweep's audit (A5).
    expect(accept($request)->status)->toBe(R::EXPIRED)
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Expired)
        ->and($request->decided_at?->equalTo($request->expires_at))->toBeTrue()
        ->and($request->decided_by)->toBeNull()
        ->and(Patient::query()->count())->toBe(0)
        ->and(AppointmentSchedule::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'booking_request.expired')->sole()->actor_type)->toBe(AuditActorType::System)
        ->and(AuditLog::query()->where('action', 'booking_request.accepted')->count())->toBe(0);

    // A second try is "already handled", and nothing is written twice.
    expect(accept($request)->status)->toBe(R::ALREADY_HANDLED)
        ->and(AuditLog::query()->where('action', 'booking_request.expired')->count())->toBe(1);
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

    expect(fn () => accept($request))->toThrow(AuthorizationException::class);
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

// ─── The accept audit records the therapist's choice ───────────────────────

/**
 * The phone's situation in which `$choice` is offered for a request from 71 123 456. Returns the file
 * id BookFile books, null otherwise.
 */
function acceptChoiceScenario(Choice $choice, User $therapist): ?int
{
    if (in_array($choice, [Choice::LinkExisting, Choice::CreateDependent, Choice::BookFile], true)) {
        $owner = User::factory()->patient()->create(['first_name' => 'Nada', 'last_name' => 'Fares', 'phone' => '+96171123456']);
    }

    if (in_array($choice, [Choice::RestoreFile, Choice::CreateNew], true)) {
        createRequestPatient($therapist, '71 123 456', 'Nada', 'Fares')->delete();
    }

    if ($choice !== Choice::BookFile) {
        return null;
    }

    $child = Patient::factory()->create(['user_id' => User::factory()->patient()->create(['first_name' => 'Lina', 'last_name' => 'Fares', 'phone' => null])->id, 'therapist_id' => $therapist->id]);
    GuardianPatient::factory()->create(['guardian_user_id' => $owner->id, 'patient_id' => $child->id, 'relationship' => 'mother']);

    return $child->id;
}

it('records the therapist choice on the accept audit, and no name or phone', function (Choice $choice): void {
    [$therapist, [$location]] = acceptSetUp();
    $fileId = acceptChoiceScenario($choice, $therapist);
    $request = acceptPending($therapist, $location, '71 123 456', 'Karim Fares');

    $result = app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData(
        $request->id,
        $choice,
        $choice === Choice::CreateDependent ? 'mother' : null,
        patientId: $fileId,
    ));

    $log = AuditLog::query()->where('action', 'booking_request.accepted')->sole();

    expect($result->status)->toBe(R::ACCEPTED)
        ->and($log->new_values['resolution'])->toBe($choice->value)
        ->and($log->actor_type)->toBe(AuditActorType::Therapist)
        ->and($log->user_id)->toBe($therapist->id)
        ->and(json_encode($log->new_values))->not->toContain('Karim')->not->toContain('Nada')->not->toContain('Lina')
        ->not->toContain('71123456')->not->toContain('+961');
})->with([
    'no choice needed' => [Choice::Auto],
    'link existing' => [Choice::LinkExisting],
    'create dependent' => [Choice::CreateDependent],
    'restore file' => [Choice::RestoreFile],
    'create new' => [Choice::CreateNew],
    'book file' => [Choice::BookFile],
]);

it('F04 lets a parent who is only a guardian book for themself and get their own file', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $guardian = User::factory()->patient()->create(['first_name' => 'Nada', 'last_name' => 'Fares', 'phone' => '+96171123456']);
    $child = Patient::factory()->create(['user_id' => User::factory()->patient()->create(['phone' => null])->id, 'therapist_id' => $therapist->id]);
    GuardianPatient::factory()->create(['guardian_user_id' => $guardian->id, 'patient_id' => $child->id, 'relationship' => 'mother']);
    $request = acceptPending($therapist, $location, '71 123 456', 'Nada Fares');

    expect(accept($request, Choice::LinkExisting)->status)->toBe(R::ACCEPTED)
        ->and(Patient::query()->where('user_id', $guardian->id)->count())->toBe(1)
        ->and(AppointmentSchedule::query()->sole()->patient_id)->toBe(Patient::query()->where('user_id', $guardian->id)->value('id'))
        ->and(User::query()->where('phone', '+96171123456')->count())->toBe(1)
        ->and(GuardianPatient::query()->active()->where('patient_id', $child->id)->count())->toBe(1);
});
