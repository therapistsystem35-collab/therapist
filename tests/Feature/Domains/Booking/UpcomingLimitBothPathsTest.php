<?php

use App\Domains\Appointments\Enums\AppointmentSource;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Actions\CreateBookingRequestAction;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Illuminate\Support\Collection;

require_once __DIR__.'/Support/CreateRequestTestHelpers.php';

// The upcoming online bookings limit counts per phone and per patient, on the public link and the portal alike.

/** Public link, returning patient by booking code, from the phone given. */
function limitPublic(User $therapist, TherapistLocation $location, Patient $patient, string $phone, string $startTime): string
{
    createRequestPhone($therapist, $phone);

    return createRequestSubmit($therapist, $location, [
        'patientType' => BookingPatientType::Returning,
        'bookingCode' => bookingCodeFor($patient),
        'fullName' => null,
        'startTime' => $startTime,
    ])->status;
}

/** Patient portal, signed in as $viewer, booking for $patient. */
function limitPortal(User $therapist, TherapistLocation $location, Patient $patient, User $viewer, string $startTime): string
{
    test()->actingAs($viewer);

    return app(CreateBookingRequestAction::class)->executeForPortal(createRequestData($therapist, $location, [
        'patientType' => BookingPatientType::Returning,
        'patientId' => $patient->id,
        'fullName' => null,
        'startTime' => $startTime,
        'ip' => '127.0.0.1',
    ]), $viewer)->status;
}

it('rejects a third booking on the public link', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['max_upcoming_per_phone' => 2], [3]);
    $patient = createRequestPatient($therapist, '71 123 456');

    expect(limitPublic($therapist, $location, $patient, '71 123 456', '10:00'))->toBe(R::CONFIRMED)
        ->and(limitPublic($therapist, $location, $patient, '71 123 456', '12:00'))->toBe(R::CONFIRMED)
        ->and(limitPublic($therapist, $location, $patient, '71 123 456', '14:00'))->toBe(R::UPCOMING_LIMIT);
});

it('rejects a third booking on the portal', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['max_upcoming_per_phone' => 2], [3]);
    $patient = createRequestPatient($therapist, '71 123 456');
    $viewer = User::query()->findOrFail($patient->user_id);

    expect(limitPortal($therapist, $location, $patient, $viewer, '10:00'))->toBe(R::CONFIRMED)
        ->and(limitPortal($therapist, $location, $patient, $viewer, '12:00'))->toBe(R::CONFIRMED)
        ->and(limitPortal($therapist, $location, $patient, $viewer, '14:00'))->toBe(R::UPCOMING_LIMIT);
});

it('counts one patient across two viewers with different phones', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['max_upcoming_per_phone' => 2], [3]);
    $patient = createRequestPatient($therapist, '71 123 456');
    $own = User::query()->findOrFail($patient->user_id);
    $guardian = User::factory()->patient()->create(['phone' => '+96171999888']);
    GuardianPatient::factory()->create(['guardian_user_id' => $guardian->id, 'patient_id' => $patient->id, 'relationship' => 'mother']);

    expect(limitPortal($therapist, $location, $patient, $own, '10:00'))->toBe(R::CONFIRMED)
        ->and(limitPortal($therapist, $location, $patient, $own, '12:00'))->toBe(R::CONFIRMED)
        ->and(limitPortal($therapist, $location, $patient, $guardian, '14:00'))->toBe(R::UPCOMING_LIMIT);
});

it('counts public link and portal bookings of the same patient together', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['max_upcoming_per_phone' => 2], [3]);
    $patient = createRequestPatient($therapist, '71 123 456');
    $viewer = User::query()->findOrFail($patient->user_id);

    expect(limitPublic($therapist, $location, $patient, '71 123 456', '10:00'))->toBe(R::CONFIRMED)
        ->and(limitPublic($therapist, $location, $patient, '71 123 456', '12:00'))->toBe(R::CONFIRMED)
        ->and(limitPortal($therapist, $location, $patient, $viewer, '14:00'))->toBe(R::UPCOMING_LIMIT);
});

/** Books $patient twice on the portal (the limit is 2), and returns the appointments created. */
function limitFill(User $therapist, TherapistLocation $location, Patient $patient, User $viewer): Collection
{
    limitPortal($therapist, $location, $patient, $viewer, '10:00');
    limitPortal($therapist, $location, $patient, $viewer, '12:00');

    return AppointmentSchedule::query()->where('patient_id', $patient->id)->get();
}

it('does not count a cancelled appointment', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['max_upcoming_per_phone' => 2], [3]);
    $patient = createRequestPatient($therapist, '71 123 456');
    $viewer = User::query()->findOrFail($patient->user_id);

    limitFill($therapist, $location, $patient, $viewer)->first()
        ->update(['status' => AppointmentStatus::Cancelled->value]);

    expect(limitPortal($therapist, $location, $patient, $viewer, '14:00'))->toBe(R::CONFIRMED);
});

it('does not count a past appointment', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['max_upcoming_per_phone' => 2], [3]);
    $patient = createRequestPatient($therapist, '71 123 456');
    $viewer = User::query()->findOrFail($patient->user_id);

    limitFill($therapist, $location, $patient, $viewer)->first()->update(['date' => '2026-11-01']);

    expect(limitPortal($therapist, $location, $patient, $viewer, '14:00'))->toBe(R::CONFIRMED);
});

it('does not count a manual appointment', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['max_upcoming_per_phone' => 2], [3]);
    $patient = createRequestPatient($therapist, '71 123 456');
    $viewer = User::query()->findOrFail($patient->user_id);

    limitFill($therapist, $location, $patient, $viewer)->first()
        ->update(['source' => AppointmentSource::Manual->value]);

    expect(limitPortal($therapist, $location, $patient, $viewer, '14:00'))->toBe(R::CONFIRMED);
});

it('limits a dependent on the guardian phone by the phone count', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['max_upcoming_per_phone' => 2], [3]);
    $owner = createRequestPatient($therapist, '71 123 456');
    $child = createRequestDependent($therapist, $owner);
    $guardian = User::query()->findOrFail($owner->user_id);

    expect(limitPortal($therapist, $location, $owner, $guardian, '10:00'))->toBe(R::CONFIRMED)
        ->and(limitPortal($therapist, $location, $owner, $guardian, '12:00'))->toBe(R::CONFIRMED)
        ->and(limitPortal($therapist, $location, $child, $guardian, '14:00'))->toBe(R::UPCOMING_LIMIT);
});

it('does not let the first patient count block another patient on a different phone', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['max_upcoming_per_phone' => 2], [3]);
    $first = createRequestPatient($therapist, '71 123 456');
    $other = createRequestPatient($therapist, '71 222 333', 'Lina', 'Haddad');

    limitFill($therapist, $location, $first, User::query()->findOrFail($first->user_id));

    expect(limitPortal($therapist, $location, $other, User::query()->findOrFail($other->user_id), '14:00'))->toBe(R::CONFIRMED);
});

it('limits per therapist: bookings with therapist A do not block the same account at therapist B', function (): void {
    [$a, [$locationA]] = createRequestSetUp(['max_upcoming_per_phone' => 2], [3]);
    [$b, , [$locationB]] = availabilityScenario(['max_upcoming_per_phone' => 2], [3]);
    availabilityHours($b, $locationB, [0, 1, 2, 3, 4, 5, 6], '08:00', '20:00');
    $patientA = createRequestPatient($a, '71 123 456');
    $viewer = User::query()->findOrFail($patientA->user_id);
    $patientB = Patient::factory()->create(['user_id' => $viewer->id, 'therapist_id' => $b->id]);

    limitFill($a, $locationA, $patientA, $viewer);

    expect(limitPortal($a, $locationA, $patientA, $viewer, '14:00'))->toBe(R::UPCOMING_LIMIT)
        ->and(limitPortal($b, $locationB, $patientB, $viewer, '10:00'))->toBe(R::CONFIRMED);
});
