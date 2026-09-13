<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\AppointmentBookingModal;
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

function subjectiveBookingPage(int $patientId)
{
    return Livewire::withQueryParams(['patient_id' => EncryptedId::encode($patientId)])
        ->test(PatientSubjectiveInfo::class);
}

function subjectiveBookingModal()
{
    return Livewire::test(AppointmentBookingModal::class);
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

    $html = subjectiveBookingPage($patient->id)->html();

    expect($html)
        ->toContain('x-on:click="openBookingModal()"')
        ->toContain('Book now')
        ->toContain('appointment-form-title')
        ->toContain('New appointment')
        ->not->toMatch('/<a[^>]*class="pp-info-chip pp-info-chip--action"[^>]*>\s*<span class="pp-info-chip__k">Next visit<\/span>/s');
});

it('open-appointment-booking sets booking form defaults for the current patient', function (): void {
    $user = subjectiveBookingTherapist();
    $patient = makePatient((int) $user->id);
    $patientName = trim(($patient->user?->first_name ?? '').' '.($patient->user?->last_name ?? ''));
    actingAs($user);

    subjectiveBookingModal()
        ->dispatch('open-appointment-booking', patientId: (int) $patient->id, patientName: $patientName)
        ->assertSet('showSlideover', true)
        ->assertSet('newDate', '2026-06-01')
        ->assertSet('newType', AppointmentType::FollowUp->value)
        ->assertSet('newLocationType', AppointmentLocationType::Clinic->value)
        ->assertSet('newTime', '09:00')
        ->assertSet('newDuration', '45')
        ->assertSet('selectedPatientId', (int) $patient->id)
        ->assertSet('newPatient', $patientName);
});

it('saveAppointment creates an appointment from the shared booking modal on subjective context', function (): void {
    $user = subjectiveBookingTherapist();
    $patient = makePatient((int) $user->id);
    actingAs($user);

    subjectiveBookingModal()
        ->call('openSlideover')
        ->call('selectPatient', (int) $patient->id, 'Subjective Patient')
        ->set('newDate', '2026-06-10')
        ->set('newTime', '10:00')
        ->set('newDuration', '45')
        ->set('newType', AppointmentType::FollowUp->value)
        ->call('saveAppointment')
        ->assertDispatched('close-appointment-modal')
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
