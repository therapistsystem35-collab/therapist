<?php

declare(strict_types=1);

use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentSource;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

/*
|--------------------------------------------------------------------------
| appointment_schedules.source plumbing (T1 scope 6.3, 6.4; spec 16.9.1)
|--------------------------------------------------------------------------
|
| Provenance drives strikes and the per-phone upcoming limit, so it must default
| correctly and must be impossible to rewrite through the ordinary edit path.
|
*/

/**
 * A therapist with a profile and one owned clinic location.
 *
 * @return array{0: User, 1: TherapistLocation}
 */
function sourceTestTherapistWithLocation(): array
{
    $profile = TherapistProfile::factory()->create();
    $therapist = $profile->user;
    $location = TherapistLocation::factory()->create([
        'therapist_profile_id' => $profile->id,
        'is_default' => true,
    ]);

    return [$therapist, $location];
}

function sourceTestPatientFor(User $therapist): Patient
{
    return Patient::factory()->create(['therapist_id' => $therapist->id]);
}

function sourceTestCreateData(
    User $therapist,
    TherapistLocation $location,
    Patient $patient,
    ?AppointmentSource $source = null,
): CreateAppointmentData {
    $args = [
        'therapistId' => (int) $therapist->id,
        'patientId' => (int) $patient->id,
        'guestPatientName' => null,
        'date' => now()->addDays(5)->toDateString(),
        'time' => '10:00:00',
        'duration' => 45,
        'type' => AppointmentType::cases()[0],
        'injuryId' => null,
        'notes' => null,
        'locationType' => AppointmentLocationType::Clinic,
        'therapistLocationId' => (int) $location->id,
    ];

    if ($source !== null) {
        $args['source'] = $source;
    }

    return new CreateAppointmentData(...$args);
}

it('defaults a created appointment to manual when no source is passed', function (): void {
    [$therapist, $location] = sourceTestTherapistWithLocation();
    $patient = sourceTestPatientFor($therapist);

    $appointment = app(AppointmentService::class)->create(
        sourceTestCreateData($therapist, $location, $patient),
    );

    expect($appointment->source)->toBe(AppointmentSource::Manual);
});

it('stores online_booking when the accept path passes it', function (): void {
    [$therapist, $location] = sourceTestTherapistWithLocation();
    $patient = sourceTestPatientFor($therapist);

    $appointment = app(AppointmentService::class)->create(
        sourceTestCreateData($therapist, $location, $patient, AppointmentSource::OnlineBooking),
    );

    expect($appointment->source)->toBe(AppointmentSource::OnlineBooking)
        ->and(DB::table('appointment_schedules')->where('id', $appointment->id)->value('source'))
        ->toBe('online_booking');
});

it('defaults to manual on a direct repository create', function (): void {
    [$therapist, $location] = sourceTestTherapistWithLocation();

    $appointment = app(AppointmentRepository::class)->create([
        'therapist_id' => $therapist->id,
        'patient_id' => null,
        'guest_patient_name' => 'Walk-in',
        'date' => now()->addDay()->toDateString(),
        'time' => '11:00:00',
        'timezone' => 'Asia/Beirut',
        'duration' => 30,
        'type' => AppointmentType::cases()[0]->value,
        'location_type' => AppointmentLocationType::Clinic->value,
        'therapist_location_id' => $location->id,
        'notes' => null,
    ]);

    expect($appointment->fresh()->source)->toBe(AppointmentSource::Manual);
});

it('cannot change source through the repository update path', function (): void {
    $appointment = AppointmentSchedule::factory()->onlineBooking()->create();

    app(AppointmentRepository::class)->update($appointment->id, [
        'source' => AppointmentSource::Manual->value,
        'notes' => 'edited',
    ]);

    $fresh = $appointment->fresh();

    // The note changed, proving the update ran; the source did not.
    expect($fresh->notes)->toBe('edited')
        ->and($fresh->source)->toBe(AppointmentSource::OnlineBooking);
});

it('cannot change source by editing an appointment through the service', function (): void {
    [$therapist, $location] = sourceTestTherapistWithLocation();
    $patient = sourceTestPatientFor($therapist);

    $appointment = app(AppointmentService::class)->create(
        sourceTestCreateData($therapist, $location, $patient, AppointmentSource::OnlineBooking),
    );

    app(AppointmentService::class)->update(
        new UpdateAppointmentData(
            appointmentId: (int) $appointment->id,
            date: now()->addDays(6)->toDateString(),
            time: '14:00:00',
            duration: 60,
            type: AppointmentType::cases()[0],
            injuryId: null,
            notes: 'rescheduled',
            locationType: AppointmentLocationType::Clinic,
            therapistLocationId: (int) $location->id,
        ),
        (int) $therapist->id,
    );

    expect($appointment->fresh()->source)->toBe(AppointmentSource::OnlineBooking);
});

it('keeps a guest-name upgrade from resetting provenance', function (): void {
    // coerceGuestNameToOwnedPatient() rebuilds the DTO. If `source` were dropped
    // in that rebuild, an online booking for a typed patient name would silently
    // become manual.
    [$therapist, $location] = sourceTestTherapistWithLocation();
    $patient = sourceTestPatientFor($therapist);
    $fullName = $patient->user->first_name.' '.$patient->user->last_name;

    $appointment = app(AppointmentService::class)->create(new CreateAppointmentData(
        therapistId: (int) $therapist->id,
        patientId: null,
        guestPatientName: $fullName,
        date: now()->addDays(4)->toDateString(),
        time: '09:30:00',
        duration: 45,
        type: AppointmentType::cases()[0],
        injuryId: null,
        notes: null,
        locationType: AppointmentLocationType::Clinic,
        therapistLocationId: (int) $location->id,
        source: AppointmentSource::OnlineBooking,
    ));

    expect($appointment->source)->toBe(AppointmentSource::OnlineBooking);
});

it('exposes isOnlineBooking only for the online value', function (): void {
    expect(AppointmentSource::OnlineBooking->isOnlineBooking())->toBeTrue()
        ->and(AppointmentSource::Manual->isOnlineBooking())->toBeFalse()
        ->and(AppointmentSource::values())->toBe(['manual', 'online_booking']);
});

it('defaults the factory to manual and honours the onlineBooking state', function (): void {
    expect(AppointmentSchedule::factory()->create()->source)->toBe(AppointmentSource::Manual)
        ->and(AppointmentSchedule::factory()->onlineBooking()->create()->source)
        ->toBe(AppointmentSource::OnlineBooking);
});
