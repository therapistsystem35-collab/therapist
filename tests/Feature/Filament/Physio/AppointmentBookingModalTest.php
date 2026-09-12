<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\AppointmentBookingModal;
use Carbon\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

if (! function_exists('bookingModalMakeTherapist')) {
    function bookingModalMakeTherapist(bool $withDefaultLocation = true): array
    {
        $user = User::factory()->therapist()->create([
            'email' => 'physio-modal-'.uniqid().'@theralink.test',
        ]);

        $factory = TherapistProfile::factory()->physicalTherapist();
        if ($withDefaultLocation) {
            $factory = $factory->withDefaultLocation();
        }
        $therapist = $factory->create(['user_id' => $user->id]);

        return [$user, $therapist];
    }
}

if (! function_exists('bookingModalMakePatient')) {
    function bookingModalMakePatient(TherapistProfile $therapist): Patient
    {
        $patientUser = User::factory()->patient()->create();

        return Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $therapist->user_id,
        ]);
    }
}

if (! function_exists('bookingModalMakeAppt')) {
    function bookingModalMakeAppt(
        TherapistProfile $therapist,
        Patient $patient,
        array $overrides = [],
    ): AppointmentSchedule {
        return AppointmentSchedule::create(array_merge([
            'therapist_id' => $therapist->user_id,
            'patient_id' => $patient->id,
            'date' => Carbon::now()->addDays(2)->format('Y-m-d'),
            'time' => '10:00:00',
            'duration' => 45,
            'status' => AppointmentStatus::Scheduled,
            'type' => AppointmentType::Initial,
            'location_type' => AppointmentLocationType::Clinic,
            'therapist_location_id' => $therapist->locations()->first()?->id,
            'notes' => 'Test notes',
        ], $overrides));
    }
}

if (! function_exists('bookingModalSetNewTime')) {
    function bookingModalSetNewTime(Testable $component, string $time24): Testable
    {
        [$hourPart, $minutePart] = array_pad(explode(':', $time24), 2, '00');
        $hour24 = (int) $hourPart;
        $period = $hour24 >= 12 ? 'PM' : 'AM';
        $hour12 = $hour24 % 12;

        if ($hour12 === 0) {
            $hour12 = 12;
        }

        return $component
            ->set('newTimeHour', (string) $hour12)
            ->set('newTimeMinute', str_pad((string) (int) $minutePart, 2, '0', STR_PAD_LEFT))
            ->set('newTimePeriod', $period)
            ->set('newTime', $time24);
    }
}

describe('AppointmentBookingModal standalone component', function () {

    it('mounts successfully for authenticated therapist', function (): void {
        [$user] = bookingModalMakeTherapist();
        actingAs($user);

        Livewire::test(AppointmentBookingModal::class)
            ->assertOk()
            ->assertSet('isEditing', false)
            ->assertSet('newDuration', '45')
            ->assertSet('newType', AppointmentType::FollowUp->value)
            ->assertSet('newLocationType', AppointmentLocationType::Clinic->value);
    });

    it('handles open-appointment-booking event with or without date', function (): void {
        [$user] = bookingModalMakeTherapist();
        actingAs($user);

        $component = Livewire::test(AppointmentBookingModal::class);

        $component->dispatch('open-appointment-booking', dateStr: '2026-06-15');

        expect($component->get('newDate'))->toBe('2026-06-15');
        expect($component->get('isEditing'))->toBeFalse();

        $component->dispatch('open-appointment-booking');

        expect($component->get('isEditing'))->toBeFalse();
    });

    it('creates appointment with valid registered patient and dispatches appointment-saved', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist();
        $patient = bookingModalMakePatient($therapist);
        actingAs($user);

        $clinicLoc = $therapist->locations()->first();

        $testable = Livewire::test(AppointmentBookingModal::class)
            ->set('newPatient', 'Registered Patient')
            ->set('selectedPatientId', $patient->id)
            ->set('selectedPatientLabel', 'Registered Patient')
            ->set('newDate', '2026-06-20');

        bookingModalSetNewTime($testable, '09:30')
            ->set('newDuration', 45)
            ->set('newType', AppointmentType::Initial->value)
            ->set('newLocationType', AppointmentLocationType::Clinic->value)
            ->set('newTherapistLocationId', (string) $clinicLoc->id)
            ->set('newNotes', 'Initial exam note')
            ->call('saveAppointment')
            ->assertDispatched('appointment-saved')
            ->assertDispatched('close-appointment-modal')
            ->assertDispatched('appointments-updated');

        $appt = AppointmentSchedule::where('therapist_id', $therapist->user_id)
            ->where('patient_id', $patient->id)
            ->first();

        expect($appt)->not->toBeNull()
            ->and($appt->notes)->toBe('Initial exam note')
            ->and((int) $appt->duration)->toBe(45);
    });

    it('creates walk-in guest appointment when patient id is zero', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist();
        actingAs($user);

        $clinicLoc = $therapist->locations()->first();

        $testable = Livewire::test(AppointmentBookingModal::class)
            ->set('newPatient', 'Walk-In Guest Patient')
            ->set('selectedPatientId', 0)
            ->set('selectedPatientLabel', '')
            ->set('newDate', '2026-06-21');

        bookingModalSetNewTime($testable, '11:00')
            ->set('newDuration', 30)
            ->set('newType', AppointmentType::FollowUp->value)
            ->set('newLocationType', AppointmentLocationType::Clinic->value)
            ->set('newTherapistLocationId', (string) $clinicLoc->id)
            ->call('saveAppointment')
            ->assertDispatched('appointment-saved')
            ->assertDispatched('close-appointment-modal');

        $appt = AppointmentSchedule::where('therapist_id', $therapist->user_id)
            ->where('guest_patient_name', 'Walk-In Guest Patient')
            ->first();

        expect($appt)->not->toBeNull()
            ->and($appt->patient_id)->toBeNull();
    });

    it('handles open-appointment-edit event and updates existing appointment', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist();
        $patient = bookingModalMakePatient($therapist);
        $appt = bookingModalMakeAppt($therapist, $patient, [
            'notes' => 'Original notes',
            'duration' => 45,
        ]);
        actingAs($user);

        $encryptedId = EncryptedId::encode($appt->id);

        $component = Livewire::test(AppointmentBookingModal::class);

        $component->dispatch('open-appointment-edit', encryptedId: $encryptedId);

        expect($component->get('isEditing'))->toBeTrue()
            ->and($component->get('editingApptId'))->toBe($encryptedId)
            ->and($component->get('newNotes'))->toBe('Original notes');

        $component->set('newNotes', 'Updated session notes')
            ->set('newDuration', 60)
            ->call('saveAppointment')
            ->assertDispatched('appointment-saved')
            ->assertDispatched('close-appointment-modal');

        $appt->refresh();
        expect($appt->notes)->toBe('Updated session notes')
            ->and((int) $appt->duration)->toBe(60);
    });

    it('rejects save when patient name is empty', function (): void {
        [$user] = bookingModalMakeTherapist();
        actingAs($user);

        Livewire::test(AppointmentBookingModal::class)
            ->set('newPatient', '')
            ->set('selectedPatientId', 0)
            ->set('newDate', '2026-06-20')
            ->call('saveAppointment')
            ->assertHasErrors(['newPatient']);
    });

    it('rejects save when duration is invalid', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist();
        $patient = bookingModalMakePatient($therapist);
        actingAs($user);

        Livewire::test(AppointmentBookingModal::class)
            ->set('selectedPatientId', $patient->id)
            ->set('newPatient', 'Patient')
            ->set('newDuration', 999)
            ->call('saveAppointment')
            ->assertHasErrors(['newDuration']);
    });

    it('rejects save when clinic location is required but unselected on automated plan', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist(withDefaultLocation: false);
        assignTherapistPlanFeatures($user, SubscriptionPlanFeatureCatalog::basicFeatures());
        $patient = bookingModalMakePatient($therapist);
        actingAs($user);

        $testable = Livewire::test(AppointmentBookingModal::class)
            ->set('selectedPatientId', $patient->id)
            ->set('newPatient', 'Patient')
            ->set('newDate', '2026-06-20')
            ->set('newDuration', 45)
            ->set('newLocationType', AppointmentLocationType::Clinic->value)
            ->set('newTherapistLocationId', '');

        bookingModalSetNewTime($testable, '10:00')
            ->call('saveAppointment')
            ->assertHasErrors(['newTherapistLocationId']);
    });

    it('refuses to open or update another therapist appointment (cross-tenant IDOR)', function (): void {
        [$user1, $therapist1] = bookingModalMakeTherapist();
        [$user2, $therapist2] = bookingModalMakeTherapist();

        $patient = bookingModalMakePatient($therapist2);
        $appt = bookingModalMakeAppt($therapist2, $patient);

        actingAs($user1);

        $encryptedId = EncryptedId::encode($appt->id);

        Livewire::test(AppointmentBookingModal::class)
            ->call('openEdit', $encryptedId)
            ->assertSet('editingApptId', '')
            ->assertSet('isEditing', false);

        expect(AppointmentSchedule::find($appt->id)->therapist_id)->toBe($therapist2->user_id);
    });

    it('saves draft via saveAppointmentFromClient', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist();
        $patient = bookingModalMakePatient($therapist);
        actingAs($user);

        $clinicLoc = $therapist->locations()->first();

        $draft = [
            'newPatient' => 'Client Draft Patient',
            'selectedPatientId' => $patient->id,
            'selectedPatientLabel' => 'Client Draft Patient',
            'newDate' => '2026-06-25',
            'newTime' => '14:00',
            'newTimeHour' => '2',
            'newTimeMinute' => '00',
            'newTimePeriod' => 'PM',
            'newDuration' => 30,
            'newType' => AppointmentType::FollowUp->value,
            'newLocationType' => AppointmentLocationType::Clinic->value,
            'newTherapistLocationId' => (string) $clinicLoc->id,
            'newNotes' => 'Client draft note',
        ];

        Livewire::test(AppointmentBookingModal::class)
            ->call('saveAppointmentFromClient', $draft)
            ->assertDispatched('appointment-saved')
            ->assertDispatched('close-appointment-modal');

        $appt = AppointmentSchedule::where('therapist_id', $therapist->user_id)
            ->where('notes', 'Client draft note')
            ->first();

        expect($appt)->not->toBeNull()
            ->and($appt->patient_id)->toBe($patient->id);
    });
});
