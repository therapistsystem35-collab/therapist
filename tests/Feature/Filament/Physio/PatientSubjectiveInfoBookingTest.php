<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientSubjectiveInfo;
use Carbon\Carbon;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

function subjectiveBookingTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->withDefaultLocation()->create(['user_id' => $user->id]);

    return $user;
}

function subjectiveBookingComponent(int $patientId)
{
    return Livewire::withQueryParams(['patient_id' => EncryptedId::encode($patientId)])
        ->test(PatientSubjectiveInfo::class);
}

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::create(2026, 6, 1, 10, 0, 0));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('opens the booking form from book now instead of linking to the patient profile', function (): void {
    $user = subjectiveBookingTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    $html = subjectiveBookingComponent($patient->id)->html();

    expect($html)
        ->toContain('x-on:click="openBookingModal()"')
        ->toContain('Book now')
        ->toContain('patient-booking-appointment-title')
        ->toContain('New appointment')
        ->not->toMatch('/<a[^>]*class="pp-info-chip pp-info-chip--action"[^>]*>\s*<span class="pp-info-chip__k">Next visit<\/span>/s');
});

it('openBookingPanel sets booking form defaults on subjective info', function (): void {
    $user = subjectiveBookingTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    subjectiveBookingComponent($patient->id)
        ->call('openBookingPanel')
        ->assertSet('bookingDate', '2026-06-01')
        ->assertSet('bookingType', AppointmentType::FollowUp->value)
        ->assertSet('bookingLocationType', AppointmentLocationType::Clinic->value)
        ->assertSet('bookingTime', '09:00')
        ->assertSet('bookingDuration', '45');
});

it('saveBooking creates an appointment from the subjective info page', function (): void {
    $user = subjectiveBookingTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    subjectiveBookingComponent($patient->id)
        ->call('openBookingPanel')
        ->set('bookingDate', '2026-06-10')
        ->set('bookingTime', '10:00')
        ->set('bookingDuration', '45')
        ->set('bookingType', AppointmentType::FollowUp->value)
        ->call('saveBooking')
        ->assertDispatched('close-booking-modal')
        ->assertNotified()
        ->assertNoRedirect();

    $appt = AppointmentSchedule::where('patient_id', $patient->id)->first();
    expect($appt)->not->toBeNull()
        ->and($appt->status)->toBe(AppointmentStatus::Scheduled)
        ->and($appt->therapist_id)->toBe($user->id);
});

it('cannot mount subjective info for a patient owned by another therapist', function (): void {
    $owner = subjectiveBookingTherapist();
    $intruder = subjectiveBookingTherapist();
    $patient = makePatient((int) $owner->id);
    actingAs($intruder);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode($patient->id)])
        ->test(PatientSubjectiveInfo::class)
        ->assertForbidden();
});
