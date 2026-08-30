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

// ─────────────────────────────────────────────────────────────────────────────
// Helpers
// ─────────────────────────────────────────────────────────────────────────────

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

// ═════════════════════════════════════════════════════════════════════════════
// Panel open / close
// ═════════════════════════════════════════════════════════════════════════════

it('openBookingPanel sets booking form defaults', function (): void {
    $user    = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->assertSet('bookingType', AppointmentType::FollowUp->value)
        ->assertSet('bookingLocationType', AppointmentLocationType::Clinic->value)
        ->assertSet('bookingTime', '09:00')
        ->assertSet('bookingTimeHour', '9')
        ->assertSet('bookingTimeMinute', '00')
        ->assertSet('bookingTimePeriod', 'AM')
        ->assertSet('bookingDuration', '45')
        ->assertSet('bookingNotes', '');
});

it('opening booking panel defaults bookingDate to today', function (): void {
    $user    = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->assertSet('bookingDate', '2026-06-01');
});

it('resetBookingForm clears validation and conflict flag', function (): void {
    $user    = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->set('bookingNotes', 'test note')
        ->call('resetBookingForm')
        ->assertSet('bookingConflictWarn', false)
        ->assertSet('bookingNotes', '');
});

// ═════════════════════════════════════════════════════════════════════════════
// saveBooking — success path
// ═════════════════════════════════════════════════════════════════════════════

it('saveBooking creates an appointment with the profile patient pre-filled', function (): void {
    $user    = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->set('bookingDate', '2026-06-10')
        ->set('bookingTime', '10:00')
        ->set('bookingDuration', '45')
        ->set('bookingType', AppointmentType::FollowUp->value)
        ->call('saveBooking');

    $appt = AppointmentSchedule::where('patient_id', $patient->id)->first();
    expect($appt)->not->toBeNull();
    expect($appt->patient_id)->toBe($patient->id);
    expect($appt->status)->toBe(AppointmentStatus::Scheduled);
});

it('saveBooking sets status to scheduled', function (): void {
    $user    = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->set('bookingDate', '2026-06-10')
        ->set('bookingTime', '10:00')
        ->set('bookingDuration', '45')
        ->set('bookingType', AppointmentType::Initial->value)
        ->call('saveBooking');

    expect(AppointmentSchedule::where('patient_id', $patient->id)->first()->status)
        ->toBe(AppointmentStatus::Scheduled);
});

it('saveBooking uses the therapist from the auth session — not a user-supplied value', function (): void {
    $user    = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    $profile = $user->therapistProfile;
    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->set('bookingDate', '2026-06-10')
        ->set('bookingTime', '10:00')
        ->set('bookingDuration', '45')
        ->set('bookingType', AppointmentType::FollowUp->value)
        ->call('saveBooking');

    expect(AppointmentSchedule::where('patient_id', $patient->id)->first()->therapist_id)
        ->toBe($user->id);
});

it('saveBooking closes the panel and dispatches a success notify', function (): void {
    $user    = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->set('bookingDate', '2026-06-10')
        ->set('bookingTime', '10:00')
        ->set('bookingDuration', '45')
        ->set('bookingType', AppointmentType::FollowUp->value)
        ->call('saveBooking')
        ->assertDispatched('close-booking-modal')
        ->assertNotified();
});

it('stays on the patient profile page after booking — no redirect', function (): void {
    $user    = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    $component = bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->set('bookingDate', '2026-06-10')
        ->set('bookingTime', '10:00')
        ->set('bookingDuration', '45')
        ->set('bookingType', AppointmentType::FollowUp->value)
        ->call('saveBooking');

    $component->assertDispatched('close-booking-modal');
    $component->assertNoRedirect();
});

it('saves optional notes when provided', function (): void {
    $user    = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->set('bookingDate', '2026-06-10')
        ->set('bookingTime', '10:00')
        ->set('bookingDuration', '45')
        ->set('bookingType', AppointmentType::FollowUp->value)
        ->set('bookingNotes', '  bring x-ray  ')
        ->call('saveBooking');

    expect(AppointmentSchedule::where('patient_id', $patient->id)->first()->notes)
        ->toBe('bring x-ray');
});

it('saves null notes when bookingNotes is blank', function (): void {
    $user    = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->set('bookingDate', '2026-06-10')
        ->set('bookingTime', '10:00')
        ->set('bookingDuration', '45')
        ->set('bookingType', AppointmentType::FollowUp->value)
        ->set('bookingNotes', '')
        ->call('saveBooking');

    expect(AppointmentSchedule::where('patient_id', $patient->id)->first()->notes)
        ->toBeNull();
});

// ═════════════════════════════════════════════════════════════════════════════
// saveBooking — validation
// ═════════════════════════════════════════════════════════════════════════════

it('requires bookingDate to save', function (): void {
    $user    = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->set('bookingDate', '')
        ->call('saveBooking')
        ->assertHasErrors(['bookingDate']);
});

it('requires a valid bookingTimePeriod to save', function (): void {
    $user    = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->set('bookingDate', '2026-06-10')
        ->set('bookingTimePeriod', 'XX')
        ->call('saveBooking')
        ->assertHasErrors(['bookingTimePeriod']);
});

it('setBookingTimePeriod updates the 24-hour bookingTime', function (): void {
    $user    = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->set('bookingTimeHour', '2')
        ->set('bookingTimeMinute', '30')
        ->call('setBookingTimePeriod', 'PM')
        ->assertSet('bookingTimePeriod', 'PM')
        ->assertSet('bookingTime', '14:30');
});

it('requires bookingType to be a valid enum value', function (): void {
    $user    = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->set('bookingDate', '2026-06-10')
        ->set('bookingTime', '10:00')
        ->set('bookingDuration', '45')
        ->set('bookingType', 'not-a-real-type')
        ->call('saveBooking')
        ->assertHasErrors(['bookingType']);
});

it('does not dispatch close-booking-modal when validation fails', function (): void {
    $user    = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->set('bookingDate', '')
        ->call('saveBooking')
        ->assertHasErrors(['bookingDate'])
        ->assertNotDispatched('close-booking-modal');
});

// ═════════════════════════════════════════════════════════════════════════════
// saveBooking — location_type
// ═════════════════════════════════════════════════════════════════════════════

it('persists location_type clinic by default', function (): void {
    $user    = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->set('bookingDate', '2026-06-10')
        ->set('bookingTime', '10:00')
        ->set('bookingDuration', '45')
        ->set('bookingType', AppointmentType::FollowUp->value)
        ->call('saveBooking');

    expect(AppointmentSchedule::where('patient_id', $patient->id)->first()->location_type)
        ->toBe(AppointmentLocationType::Clinic);
});

it('persists an explicit private location selection', function (): void {
    $user    = bookingMakeTherapist();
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

it('requires bookingLocationType to be a valid enum value', function (): void {
    $user    = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->set('bookingDate', '2026-06-10')
        ->set('bookingTime', '10:00')
        ->set('bookingDuration', '45')
        ->set('bookingType', AppointmentType::FollowUp->value)
        ->set('bookingLocationType', 'not-a-real-option')
        ->call('saveBooking')
        ->assertHasErrors(['bookingLocationType']);
});

it('resetBookingForm restores bookingLocationType to clinic', function (): void {
    $user    = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->set('bookingLocationType', AppointmentLocationType::Private->value)
        ->call('resetBookingForm')
        ->assertSet('bookingLocationType', AppointmentLocationType::Clinic->value);
});

it('rejects a clinic booking whose bookingTherapistLocationId points at a soft-deleted location', function (): void {
    $user    = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    $profile = $user->therapistProfile;

    // Second active location so saveBooking() skips the single-location
    // auto-fill; a third is soft-deleted and its id is what the client sends.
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

it('accepts a clinic booking against an active location when another is soft-deleted', function (): void {
    $user    = bookingMakeTherapist();
    $patient = makePatient((int) $user->id);
    $profile = $user->therapistProfile;

    $active  = $profile->locations()->create(['name' => 'South Clinic', 'is_default' => false]);
    $trashed = $profile->locations()->create(['name' => 'Old Clinic', 'is_default' => false]);
    $trashed->delete();

    actingAs($user);

    bookingMakeComponent($user, $patient->id)
        ->call('openBookingPanel')
        ->set('bookingDate', '2026-06-10')
        ->set('bookingTime', '10:00')
        ->set('bookingDuration', '45')
        ->set('bookingType', AppointmentType::FollowUp->value)
        ->set('bookingTherapistLocationId', (string) $active->id)
        ->call('saveBooking')
        ->assertHasNoErrors();

    $appt = AppointmentSchedule::where('patient_id', $patient->id)->firstOrFail();
    expect($appt->therapist_location_id)->toBe($active->id);
});

// ═════════════════════════════════════════════════════════════════════════════
// Authorization — patient must belong to the authenticated therapist
// ═════════════════════════════════════════════════════════════════════════════

it('cannot mount the profile for a patient owned by another therapist', function (): void {
    $owner    = bookingMakeTherapist();
    $intruder = bookingMakeTherapist();
    $patient  = makePatient((int) $owner->id);
    actingAs($intruder);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode($patient->id)])
        ->test(PatientProfile::class)
        ->assertForbidden();
});
