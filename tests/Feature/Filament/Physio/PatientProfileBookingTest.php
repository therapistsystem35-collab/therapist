<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use Carbon\Carbon;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

function bookingMakeTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->withDefaultLocation()->create(['user_id' => $user->id]);

    return $user;
}

function bookingMakeComponent(User $therapistUser, int $patientId)
{
    return Livewire::withQueryParams(['patient_id' => EncryptedId::encode($patientId)])
        ->test(PatientProfile::class);
}

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::create(2026, 6, 1, 10, 0, 0));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('openBookingPanel sets booking form defaults including today', function (): void {
    $user = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->assertSet('bookingDate', '2026-06-01')
        ->assertSet('bookingType', AppointmentType::FollowUp->value)
        ->assertSet('bookingLocationType', AppointmentLocationType::Clinic->value)
        ->assertSet('bookingTime', '09:00')
        ->assertSet('bookingDuration', '45')
        ->assertSet('bookingNotes', '');
});

it('saveBooking creates a scheduled appointment for the auth therapist and closes the panel', function (): void {
    $user = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->set('bookingDate', '2026-06-10')
        ->set('bookingTime', '10:00')
        ->set('bookingDuration', '45')
        ->set('bookingType', AppointmentType::FollowUp->value)
        ->set('bookingNotes', '  bring x-ray  ')
        ->call('saveBooking')
        ->assertDispatched('close-booking-modal')
        ->assertNotified()
        ->assertNoRedirect();

    $appt = AppointmentSchedule::where('patient_id', $patient->id)->first();
    expect($appt)->not->toBeNull();
    expect($appt->patient_id)->toBe($patient->id);
    expect($appt->therapist_id)->toBe($user->id);
    expect($appt->status)->toBe(AppointmentStatus::Scheduled);
    expect($appt->location_type)->toBe(AppointmentLocationType::Clinic);
    expect($appt->notes)->toBe('bring x-ray');
});

it('does not close the booking panel when validation fails', function (): void {
    $user = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->set('bookingDate', '')
        ->call('saveBooking')
        ->assertHasErrors(['bookingDate'])
        ->assertNotDispatched('close-booking-modal');
});

it('persists an explicit private location selection', function (): void {
    $user = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->set('bookingDate', '2026-06-10')
        ->set('bookingTime', '10:00')
        ->set('bookingDuration', '45')
        ->set('bookingType', AppointmentType::FollowUp->value)
        ->set('bookingLocationType', AppointmentLocationType::Private->value)
        ->call('saveBooking');

    expect(AppointmentSchedule::where('patient_id', $patient->id)->first()->location_type)
        ->toBe(AppointmentLocationType::Private);
});

it('rejects a clinic booking whose bookingTherapistLocationId points at a soft-deleted location', function (): void {
    $user = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    $profile = $user->therapistProfile;

    $profile->locations()->create(['name' => 'South Clinic', 'is_default' => false]);
    $trashed = $profile->locations()->create(['name' => 'Old Clinic', 'is_default' => false]);
    $trashed->delete();

    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->set('bookingDate', '2026-06-10')
        ->set('bookingTime', '10:00')
        ->set('bookingDuration', '45')
        ->set('bookingType', AppointmentType::FollowUp->value)
        ->set('bookingTherapistLocationId', (string) $trashed->id)
        ->call('saveBooking')
        ->assertHasErrors(['bookingTherapistLocationId']);

    expect(AppointmentSchedule::where('patient_id', $patient->id)->exists())->toBeFalse();
});

it('cannot mount the profile for a patient owned by another therapist', function (): void {
    $owner = bookingMakeTherapist();
    $intruder = bookingMakeTherapist();
    $patient = makePatient((int) $owner->id);
    actingAs($intruder);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode($patient->id)])
        ->test(PatientProfile::class)
        ->assertForbidden();
});
