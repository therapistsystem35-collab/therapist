<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Actions\CreateAppointmentAction;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\AppointmentBookingModal;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery\MockInterface;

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

if (! function_exists('bookingModalPatientDisplayName')) {
    function bookingModalPatientDisplayName(\App\Domains\Users\Models\User $user): string
    {
        return trim(collect([
            $user->first_name,
            $user->middle_name,
            $user->last_name,
        ])->filter(fn (mixed $part): bool => filled($part))->implode(' '));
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

describe('AppointmentBookingModal booking flows (migrated from AppointmentsPageTest)', function () {

    beforeEach(function (): void {
        Carbon::setTestNow(Carbon::create(2026, 5, 27, 12, 0, 0));
        cache()->flush();
    });

    afterEach(function (): void {
        Carbon::setTestNow();
    });

    // ═════════════════════════════════════════════════════════════════════════════
    // Slide-over
    // ═════════════════════════════════════════════════════════════════════════════

    it('opens the slide-over with reset patient fields', function (): void {
        [$user] = bookingModalMakeTherapist();
        actingAs($user);

        Livewire::test(AppointmentBookingModal::class)
            ->set('selectedPatientId', 42)
            ->set('newNotes', 'leftover')
            ->call('openSlideover')
            ->assertSet('showSlideover', true)
            ->assertSet('selectedPatientId', 0)
            ->assertSet('editingInjuryId', 0)
            ->assertSet('newNotes', '')
            ->assertSet('isEditing', false)
            ->assertSet('editingApptId', '')
            ->assertSet('editingPatientName', '');
    });

    it('closes the slide-over and clears edit mode flags', function (): void {
        [$user] = bookingModalMakeTherapist();
        actingAs($user);

        Livewire::test(AppointmentBookingModal::class)
            ->set('showSlideover', true)
            ->call('closeSlideover')
            ->assertSet('showSlideover', false)
            ->assertSet('isEditing', false)
            ->assertSet('editingApptId', '')
            ->assertSet('editingPatientName', '');
    });

    // ═════════════════════════════════════════════════════════════════════════════
    // Save / status transitions / delete — wired to Actions
    // ═════════════════════════════════════════════════════════════════════════════

    it('rejects saveAppointment with no patient selected or name entered', function (): void {
        [$user] = bookingModalMakeTherapist();
        actingAs($user);

        Livewire::test(AppointmentBookingModal::class)
            ->call('openSlideover')
            ->set('selectedPatientId', 0)
            ->set('newPatient', '')
            ->call('saveAppointment')
            ->assertHasErrors(['newPatient']);
    });

    it('aborts 403 when saveAppointment receives another therapist patient id', function (): void {
        [$user1] = bookingModalMakeTherapist();
        [, $therapist2] = bookingModalMakeTherapist();
        $foreignPatient = bookingModalMakePatient($therapist2);

        // CreateAppointmentAction must never be reached — the guard fires first.
        $this->mock(
            CreateAppointmentAction::class,
            fn (MockInterface $mock) => $mock->shouldNotReceive('execute'),
        );

        actingAs($user1);

        Livewire::test(AppointmentBookingModal::class)
            ->call('openSlideover')
            ->set('selectedPatientId', $foreignPatient->id)
            ->set('newDate', '2026-06-10')
            ->set('newTimeHour', '2')
            ->set('newTimeMinute', '00')
            ->set('newTimePeriod', 'PM')
            ->set('newDuration', '45')
            ->set('newType', AppointmentType::Initial->value)
            ->call('saveAppointment')
            ->assertNotified(
                Notification::make()
                    ->title('Patient not found.')
                    ->danger()
            );
    });

    it('saveAppointment calls CreateAppointmentAction with a CreateAppointmentData DTO', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist();
        $patient = bookingModalMakePatient($therapist);
        actingAs($user);

        $this->mock(
            CreateAppointmentAction::class,
            function (MockInterface $mock) use ($therapist, $patient): void {
                $mock->shouldReceive('execute')
                    ->once()
                    ->withArgs(function ($data) use ($therapist, $patient): bool {
                        return $data instanceof \App\Domains\Appointments\DTO\CreateAppointmentData
                            && $data->therapistId === $therapist->user_id
                            && $data->patientId === $patient->id
                            && $data->guestPatientName === null
                            && $data->date === '2026-06-10'
                            && $data->time === '14:00:00'
                            && $data->duration === 45
                            && $data->type === AppointmentType::Initial
                            && $data->injuryId === null
                            && $data->notes === 'first session';
                    });
            },
        );

        Livewire::test(AppointmentBookingModal::class)
            ->call('openSlideover')
            ->set('selectedPatientId', $patient->id)
            ->set('newDate', '2026-06-10')
            ->set('newTimeHour', '2')
            ->set('newTimeMinute', '00')
            ->set('newTimePeriod', 'PM')
            ->set('newDuration', '45')
            ->set('newType', AppointmentType::Initial->value)
            ->set('newNotes', '  first session  ')
            ->call('saveAppointment')
            ->assertSet('showSlideover', false)
            ->assertNotified();
    });

    it('saveAppointment accepts a typed walk-in name without selecting a profile', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist();
        actingAs($user);

        $this->mock(
            CreateAppointmentAction::class,
            function (MockInterface $mock) use ($therapist): void {
                $mock->shouldReceive('execute')
                    ->once()
                    ->withArgs(function ($data) use ($therapist): bool {
                        return $data instanceof \App\Domains\Appointments\DTO\CreateAppointmentData
                            && $data->therapistId === $therapist->user_id
                            && $data->patientId === null
                            && $data->guestPatientName === 'Walk-In Sam'
                            && $data->date === '2026-06-10'
                            && $data->time === '14:00:00'
                            && $data->duration === 50;
                    });
            },
        );

        Livewire::test(AppointmentBookingModal::class)
            ->call('openSlideover')
            ->set('selectedPatientId', 0)
            ->set('newPatient', 'Walk-In Sam')
            ->set('newDate', '2026-06-10')
            ->set('newTimeHour', '2')
            ->set('newTimeMinute', '00')
            ->set('newTimePeriod', 'PM')
            ->set('newDuration', '50')
            ->set('newType', AppointmentType::Initial->value)
            ->call('saveAppointment')
            ->assertSet('showSlideover', false)
            ->assertNotified();
    });

    it('saveAppointment auto-links when typed name exactly matches one owned patient without picker click', function (): void {
        Carbon::setTestNow(Carbon::create(2026, 6, 1, 10, 0, 0, 'Asia/Beirut'));
        config(['app.timezone' => 'Asia/Beirut']);
        Queue::fake();

        [$user, $therapist] = bookingModalMakeTherapist();
        assignTherapistBasicAutomationPlan($user);
        $patient = bookingModalMakePatient($therapist);
        $patient->user->update([
            'first_name' => 'Hsen',
            'middle_name' => null,
            'last_name' => 'Najdi',
        ]);
        actingAs($user);

        Livewire::test(AppointmentBookingModal::class)
            ->call('openSlideover')
            ->set('selectedPatientId', 0)
            ->set('newPatient', 'hsen najdi')
            ->set('newDate', '2026-06-10')
            ->set('newTimeHour', '2')
            ->set('newTimeMinute', '00')
            ->set('newTimePeriod', 'PM')
            ->set('newDuration', '45')
            ->set('newType', AppointmentType::FollowUp->value)
            ->call('saveAppointment')
            ->assertSet('showSlideover', false)
            ->assertNotified();

        $appointment = AppointmentSchedule::query()->latest('id')->first();

        expect($appointment)->not->toBeNull()
            ->and($appointment->patient_id)->toBe($patient->id)
            ->and($appointment->guest_patient_name)->toBeNull()
            ->and($appointment->reminder_job_id)->not->toBeNull();

        Queue::assertPushed(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use ($appointment): bool {
            return $job->appointmentId === $appointment->id
                && $job->jobId === $appointment->reminder_job_id;
        });

        Carbon::setTestNow();
    });

    it('saveAppointmentFromClient auto-links an exact owned name without a picker click and arms the reminder', function (): void {
        Carbon::setTestNow(Carbon::create(2026, 6, 1, 10, 0, 0, 'Asia/Beirut'));
        config(['app.timezone' => 'Asia/Beirut']);
        Queue::fake();

        [$user, $therapist] = bookingModalMakeTherapist();
        assignTherapistBasicAutomationPlan($user);
        $patient = bookingModalMakePatient($therapist);
        $patient->user->update([
            'first_name' => 'Hsen',
            'middle_name' => null,
            'last_name' => 'Najdi',
        ]);

        actingAs($user);

        Livewire::test(AppointmentBookingModal::class)
            ->call('saveAppointmentFromClient', [
                'newDate' => '2026-06-10',
                'newTimeHour' => '2',
                'newTimeMinute' => '00',
                'newTimePeriod' => 'PM',
                'newDuration' => '45',
                'newType' => AppointmentType::FollowUp->value,
                'newLocationType' => AppointmentLocationType::Clinic->value,
                'newTherapistLocationId' => (string) $therapist->locations()->first()->id,
                'newNotes' => '',
                'newPatient' => 'hsen najdi',
                'selectedPatientId' => 0,
                'selectedPatientLabel' => '',
                'injuryId' => 0,
                'originalPatientId' => 0,
            ])
            ->assertNotified();

        $appointment = AppointmentSchedule::query()->latest('id')->first();

        expect($appointment)->not->toBeNull()
            ->and($appointment->patient_id)->toBe($patient->id)
            ->and($appointment->guest_patient_name)->toBeNull()
            ->and($appointment->reminder_job_id)->not->toBeNull();

        Queue::assertPushed(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use ($appointment): bool {
            return $job->appointmentId === $appointment->id
                && $job->jobId === $appointment->reminder_job_id;
        });

        Carbon::setTestNow();
    });

    it('saveAppointment rejects ambiguous typed names shared by multiple owned patients', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist();
        actingAs($user);

        $firstUser = User::factory()->patient()->create([
            'first_name' => 'Sam',
            'middle_name' => null,
            'last_name' => 'Lee',
        ]);
        $secondUser = User::factory()->patient()->create([
            'first_name' => 'Sam',
            'middle_name' => null,
            'last_name' => 'Lee',
        ]);

        Patient::factory()->create([
            'user_id' => $firstUser->id,
            'therapist_id' => $therapist->user_id,
        ]);
        Patient::factory()->create([
            'user_id' => $secondUser->id,
            'therapist_id' => $therapist->user_id,
        ]);

        $this->mock(
            CreateAppointmentAction::class,
            fn (MockInterface $mock) => $mock->shouldNotReceive('execute'),
        );

        Livewire::test(AppointmentBookingModal::class)
            ->call('openSlideover')
            ->set('selectedPatientId', 0)
            ->set('newPatient', 'Sam Lee')
            ->set('newDate', '2026-06-10')
            ->set('newTimeHour', '2')
            ->set('newTimeMinute', '00')
            ->set('newTimePeriod', 'PM')
            ->set('newDuration', '45')
            ->set('newType', AppointmentType::FollowUp->value)
            ->call('saveAppointment')
            ->assertHasErrors(['newPatient']);
    });

    it('saveAppointmentFromClient rejects an ambiguous typed name instead of saving a guest', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist();
        actingAs($user);

        $firstUser = User::factory()->patient()->create([
            'first_name' => 'Sam',
            'middle_name' => null,
            'last_name' => 'Lee',
        ]);
        $secondUser = User::factory()->patient()->create([
            'first_name' => 'Sam',
            'middle_name' => null,
            'last_name' => 'Lee',
        ]);

        Patient::factory()->create([
            'user_id' => $firstUser->id,
            'therapist_id' => $therapist->user_id,
        ]);
        Patient::factory()->create([
            'user_id' => $secondUser->id,
            'therapist_id' => $therapist->user_id,
        ]);

        $this->mock(
            CreateAppointmentAction::class,
            fn (MockInterface $mock) => $mock->shouldNotReceive('execute'),
        );

        Livewire::test(AppointmentBookingModal::class)
            ->call('saveAppointmentFromClient', [
                'newDate' => '2026-06-10',
                'newTimeHour' => '2',
                'newTimeMinute' => '00',
                'newTimePeriod' => 'PM',
                'newDuration' => '45',
                'newType' => AppointmentType::FollowUp->value,
                'newLocationType' => AppointmentLocationType::Clinic->value,
                'newTherapistLocationId' => (string) $therapist->locations()->first()->id,
                'newNotes' => '',
                'newPatient' => 'Sam Lee',
                'selectedPatientId' => 0,
                'selectedPatientLabel' => '',
                'injuryId' => 0,
                'originalPatientId' => 0,
            ])
            ->assertHasErrors(['newPatient']);

        expect(AppointmentSchedule::query()->count())->toBe(0);
    });

    it('saveAppointmentFromClient still saves a genuine walk-in when the typed name matches nobody', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist();
        actingAs($user);

        Livewire::test(AppointmentBookingModal::class)
            ->call('saveAppointmentFromClient', [
                'newDate' => '2026-06-10',
                'newTimeHour' => '2',
                'newTimeMinute' => '00',
                'newTimePeriod' => 'PM',
                'newDuration' => '50',
                'newType' => AppointmentType::Initial->value,
                'newLocationType' => AppointmentLocationType::Clinic->value,
                'newTherapistLocationId' => (string) $therapist->locations()->first()->id,
                'newNotes' => '',
                'newPatient' => 'Walk-In Sam',
                'selectedPatientId' => 0,
                'selectedPatientLabel' => '',
                'injuryId' => 0,
                'originalPatientId' => 0,
            ])
            ->assertNotified();

        $appointment = AppointmentSchedule::query()->latest('id')->first();

        expect($appointment)->not->toBeNull()
            ->and($appointment->patient_id)->toBeNull()
            ->and($appointment->guest_patient_name)->toBe('Walk-In Sam');
    });

    describe('location_type', function (): void {

        it('defaults newLocationType to clinic when opening the slide-over', function (): void {
            [$user] = bookingModalMakeTherapist();
            actingAs($user);

            Livewire::test(AppointmentBookingModal::class)
                ->call('openSlideover')
                ->assertSet('newLocationType', AppointmentLocationType::Clinic->value);
        });

        it('persists location_type clinic by default on create', function (): void {
            [$user, $therapist] = bookingModalMakeTherapist();
            $patient = bookingModalMakePatient($therapist);
            actingAs($user);

            Livewire::test(AppointmentBookingModal::class)
                ->call('openSlideover')
                ->set('selectedPatientId', $patient->id)
                ->set('newDate', '2026-06-10')
                ->set('newTimeHour', '2')
                ->set('newTimeMinute', '00')
                ->set('newTimePeriod', 'PM')
                ->set('newDuration', '45')
                ->set('newType', AppointmentType::Initial->value)
                ->call('saveAppointment')
                ->assertNotified();

            $appt = AppointmentSchedule::query()->where('patient_id', $patient->id)->firstOrFail();
            expect($appt->location_type)->toBe(AppointmentLocationType::Clinic);
        });

        it('persists an explicit private selection on create', function (): void {
            [$user, $therapist] = bookingModalMakeTherapist();
            $patient = bookingModalMakePatient($therapist);
            actingAs($user);

            Livewire::test(AppointmentBookingModal::class)
                ->call('openSlideover')
                ->set('selectedPatientId', $patient->id)
                ->set('newDate', '2026-06-10')
                ->set('newTimeHour', '2')
                ->set('newTimeMinute', '00')
                ->set('newTimePeriod', 'PM')
                ->set('newDuration', '45')
                ->set('newType', AppointmentType::Initial->value)
                ->set('newLocationType', AppointmentLocationType::Private->value)
                ->call('saveAppointment')
                ->assertNotified();

            $appt = AppointmentSchedule::query()->where('patient_id', $patient->id)->firstOrFail();
            expect($appt->location_type)->toBe(AppointmentLocationType::Private);
        });

        it('saveAppointment calls CreateAppointmentAction with the selected locationType', function (): void {
            [$user, $therapist] = bookingModalMakeTherapist();
            $patient = bookingModalMakePatient($therapist);
            actingAs($user);

            $this->mock(
                CreateAppointmentAction::class,
                function (MockInterface $mock): void {
                    $mock->shouldReceive('execute')
                        ->once()
                        ->withArgs(fn ($data): bool => $data->locationType === AppointmentLocationType::Private);
                },
            );

            Livewire::test(AppointmentBookingModal::class)
                ->call('openSlideover')
                ->set('selectedPatientId', $patient->id)
                ->set('newDate', '2026-06-10')
                ->set('newTimeHour', '2')
                ->set('newTimeMinute', '00')
                ->set('newTimePeriod', 'PM')
                ->set('newDuration', '45')
                ->set('newType', AppointmentType::Initial->value)
                ->set('newLocationType', AppointmentLocationType::Private->value)
                ->call('saveAppointment')
                ->assertNotified();
        });

        it('rejects an invalid newLocationType value', function (): void {
            [$user, $therapist] = bookingModalMakeTherapist();
            $patient = bookingModalMakePatient($therapist);
            actingAs($user);

            Livewire::test(AppointmentBookingModal::class)
                ->call('openSlideover')
                ->set('selectedPatientId', $patient->id)
                ->set('newDate', '2026-06-10')
                ->set('newTimeHour', '2')
                ->set('newTimeMinute', '00')
                ->set('newTimePeriod', 'PM')
                ->set('newDuration', '45')
                ->set('newType', AppointmentType::Initial->value)
                ->set('newLocationType', 'not-a-real-option')
                ->call('saveAppointment')
                ->assertHasErrors(['newLocationType']);
        });

        it('openEdit prefills newLocationType from the existing appointment', function (): void {
            [$user, $therapist] = bookingModalMakeTherapist();
            $patient = bookingModalMakePatient($therapist);
            $appt = bookingModalMakeAppt($therapist, $patient, [
                'location_type' => AppointmentLocationType::Private->value,
            ]);
            actingAs($user);

            Livewire::test(AppointmentBookingModal::class)
                ->call('openEdit', EncryptedId::encode($appt->id))
                ->assertSet('newLocationType', AppointmentLocationType::Private->value);
        });

        it('updates location_type when saving an edit', function (): void {
            [$user, $therapist] = bookingModalMakeTherapist();
            $patient = bookingModalMakePatient($therapist);
            $appt = bookingModalMakeAppt($therapist, $patient, [
                'location_type' => AppointmentLocationType::Clinic->value,
            ]);
            actingAs($user);

            Livewire::test(AppointmentBookingModal::class)
                ->call('openEdit', EncryptedId::encode($appt->id))
                ->set('newDate', '2026-07-01')
                ->set('newTimeHour', '11')
                ->set('newTimeMinute', '30')
                ->set('newTimePeriod', 'AM')
                ->set('newDuration', '90')
                ->set('newType', AppointmentType::ReAssessment->value)
                ->set('newLocationType', AppointmentLocationType::Private->value)
                ->call('saveAppointment')
                ->assertNotified();

            expect($appt->fresh()->location_type)->toBe(AppointmentLocationType::Private);
        });
    });

    describe('clinic location selection by plan', function (): void {
        it('allows starter-plan therapists to book clinic appointments without a saved location', function (): void {
            $user = User::factory()->therapist()->create([
                'email' => 'physio-starter-'.uniqid().'@theralink.test',
            ]);
            $therapist = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
            assignTherapistPlanFeatures($user, SubscriptionPlanFeatureCatalog::starterFeatures());
            $patient = bookingModalMakePatient($therapist);
            actingAs($user);

            Livewire::test(AppointmentBookingModal::class)
                ->call('openSlideover')
                ->set('selectedPatientId', $patient->id)
                ->set('newDate', '2026-06-10')
                ->set('newTimeHour', '2')
                ->set('newTimeMinute', '00')
                ->set('newTimePeriod', 'PM')
                ->set('newDuration', '45')
                ->set('newType', AppointmentType::Initial->value)
                ->set('newLocationType', AppointmentLocationType::Clinic->value)
                ->set('newTherapistLocationId', '')
                ->call('saveAppointment')
                ->assertNotified()
                ->assertHasNoErrors();

            $appt = AppointmentSchedule::query()->where('patient_id', $patient->id)->first();

            expect($appt)->not->toBeNull()
                ->and($appt->location_type)->toBe(AppointmentLocationType::Clinic)
                ->and($appt->therapist_location_id)->toBeNull();
        });

        it('requires basic-plan therapists to pick a clinic location before booking clinic appointments', function (): void {
            $user = User::factory()->therapist()->create([
                'email' => 'physio-basic-'.uniqid().'@theralink.test',
            ]);
            $therapist = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
            assignTherapistPlanFeatures($user, SubscriptionPlanFeatureCatalog::basicFeatures());
            $patient = bookingModalMakePatient($therapist);
            actingAs($user);

            Livewire::test(AppointmentBookingModal::class)
                ->call('openSlideover')
                ->set('selectedPatientId', $patient->id)
                ->set('newDate', '2026-06-10')
                ->set('newTimeHour', '2')
                ->set('newTimeMinute', '00')
                ->set('newTimePeriod', 'PM')
                ->set('newDuration', '45')
                ->set('newType', AppointmentType::Initial->value)
                ->set('newLocationType', AppointmentLocationType::Clinic->value)
                ->set('newTherapistLocationId', '')
                ->call('saveAppointment')
                ->assertHasErrors(['newTherapistLocationId']);

            expect(AppointmentSchedule::query()->where('patient_id', $patient->id)->exists())->toBeFalse();
        });
    });

    describe('soft-deleted therapist_location validation', function (): void {

        it('rejects a clinic appointment whose newTherapistLocationId points at a soft-deleted location', function (): void {
            [$user, $therapist] = bookingModalMakeTherapist();
            $patient = bookingModalMakePatient($therapist);

            // Two active locations so saveAppointment() skips the single-location
            // auto-fill and keeps the client-supplied id; a third gets trashed.
            $therapist->locations()->create(['name' => 'North Clinic', 'is_default' => true]);
            $therapist->locations()->create(['name' => 'South Clinic', 'is_default' => false]);
            $trashed = $therapist->locations()->create(['name' => 'Old Clinic', 'is_default' => false]);
            $trashed->delete();

            actingAs($user);

            Livewire::test(AppointmentBookingModal::class)
                ->call('openSlideover')
                ->set('selectedPatientId', $patient->id)
                ->set('newDate', '2026-06-10')
                ->set('newTimeHour', '2')
                ->set('newTimeMinute', '00')
                ->set('newTimePeriod', 'PM')
                ->set('newDuration', '45')
                ->set('newType', AppointmentType::Initial->value)
                ->set('newLocationType', AppointmentLocationType::Clinic->value)
                ->set('newTherapistLocationId', (string) $trashed->id)
                ->call('saveAppointment')
                ->assertHasErrors(['newTherapistLocationId']);

            expect(AppointmentSchedule::query()->where('patient_id', $patient->id)->exists())->toBeFalse();
        });

        it('accepts a clinic appointment against an active location when another is soft-deleted', function (): void {
            [$user, $therapist] = bookingModalMakeTherapist();
            $patient = bookingModalMakePatient($therapist);

            $active = $therapist->locations()->create(['name' => 'North Clinic', 'is_default' => true]);
            $therapist->locations()->create(['name' => 'South Clinic', 'is_default' => false]);
            $trashed = $therapist->locations()->create(['name' => 'Old Clinic', 'is_default' => false]);
            $trashed->delete();

            actingAs($user);

            Livewire::test(AppointmentBookingModal::class)
                ->call('openSlideover')
                ->set('selectedPatientId', $patient->id)
                ->set('newDate', '2026-06-10')
                ->set('newTimeHour', '2')
                ->set('newTimeMinute', '00')
                ->set('newTimePeriod', 'PM')
                ->set('newDuration', '45')
                ->set('newType', AppointmentType::Initial->value)
                ->set('newLocationType', AppointmentLocationType::Clinic->value)
                ->set('newTherapistLocationId', (string) $active->id)
                ->call('saveAppointment')
                ->assertHasNoErrors();

            $appt = AppointmentSchedule::query()->where('patient_id', $patient->id)->firstOrFail();
            expect($appt->therapist_location_id)->toBe($active->id);
        });
    });
    // ═════════════════════════════════════════════════════════════════════════════
    // Patient live search in the slide-over
    // ═════════════════════════════════════════════════════════════════════════════
    // The legacy `getPatientSuggestions()` (returned-everyone) and
    // `getCaseOptions()` (case dropdown) methods were removed when the slide-over
    // switched to a typeahead and the case field was dropped from the UI. Their
    // tests are replaced below by the live-search coverage that exercises the
    // repository-backed flow end-to-end.

    it('openPatientPicker loads this therapist patients for the create dropdown', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist();

        $match = bookingModalMakePatient($therapist);
        $match->user->update([
            'first_name' => 'Aurelia',
            'middle_name' => null,
            'last_name' => 'Hawthorne',
            'phone' => '+1-555-0142',
        ]);
        $match->user->refresh();

        $noise = bookingModalMakePatient($therapist);
        $noise->user->update(['first_name' => 'Roland', 'last_name' => 'Smith']);

        actingAs($user);

        $component = Livewire::test(AppointmentBookingModal::class)
            ->call('openPatientPicker');

        $results = $component->get('patientPickerOptions');
        $ids = collect($results)->pluck('id')->all();

        expect($ids)->toContain($match->id)
            ->and($ids)->toContain($noise->id);

        $aurelia = collect($results)->firstWhere('id', $match->id);
        expect($aurelia['name'])->toBe(bookingModalPatientDisplayName($match->user))
            ->and($aurelia['phone'])->toBe('+1-555-0142');
    });

    it('openPatientPicker never returns another therapist patients', function (): void {
        [$user1, $therapist1] = bookingModalMakeTherapist();
        [, $therapist2] = bookingModalMakeTherapist();

        $mine = bookingModalMakePatient($therapist1);
        $mine->user->update(['first_name' => 'Shared', 'last_name' => 'Name']);

        $foreign = bookingModalMakePatient($therapist2);
        $foreign->user->update(['first_name' => 'Shared', 'last_name' => 'Name']);

        actingAs($user1);

        $ids = collect(
            Livewire::test(AppointmentBookingModal::class)
                ->call('openPatientPicker')
                ->get('patientPickerOptions')
        )->pluck('id')->all();

        expect($ids)->toContain($mine->id);
        expect($ids)->not->toContain($foreign->id);
    });

    it('openPatientPicker is idempotent and does not clear a loaded list', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist();
        bookingModalMakePatient($therapist);

        actingAs($user);

        $component = Livewire::test(AppointmentBookingModal::class)
            ->call('openPatientPicker');

        $first = $component->get('patientPickerOptions');

        $component->call('openPatientPicker');

        expect($component->get('patientPickerOptions'))->toBe($first);
    });

    it('openPatientPicker returns the picker rows for Alpine to copy locally', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist();
        $patient = bookingModalMakePatient($therapist);

        actingAs($user);

        $returned = Livewire::test(AppointmentBookingModal::class)
            ->instance()
            ->openPatientPicker();

        expect($returned)->toBeArray()
            ->and(collect($returned)->pluck('id')->all())->toContain($patient->id);
    });

    it('updatedNewPatient clears selection when the typed name diverges', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist();
        $patient = bookingModalMakePatient($therapist);
        $patient->user->update(['first_name' => 'Aurelia', 'last_name' => 'Hawthorne']);

        actingAs($user);

        Livewire::test(AppointmentBookingModal::class)
            ->call('selectPatient', $patient->id, 'Aurelia Hawthorne')
            ->assertSet('selectedPatientId', $patient->id)
            ->set('newPatient', 'Aurelia Haw')
            ->assertSet('selectedPatientId', 0)
            ->assertSet('selectedPatientLabel', '');
    });

    it('updatedNewPatient clears selection when the field is emptied', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist();
        $patient = bookingModalMakePatient($therapist);

        actingAs($user);

        Livewire::test(AppointmentBookingModal::class)
            ->call('selectPatient', $patient->id, 'Someone')
            ->set('newPatient', '')
            ->assertSet('selectedPatientId', 0)
            ->assertSet('selectedPatientLabel', '');
    });

    it('selectPatient sets the id, mirrors the name, and clears the result list', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist();
        $patient = bookingModalMakePatient($therapist);
        $patient->user->update(['first_name' => 'Aurelia', 'last_name' => 'Hawthorne']);

        actingAs($user);

        Livewire::test(AppointmentBookingModal::class)
            ->set('newPatient', 'aurelia')
            ->call('selectPatient', $patient->id, 'Aurelia Hawthorne')
            ->assertSet('selectedPatientId', $patient->id)
            ->assertSet('newPatient', 'Aurelia Hawthorne')
            ->assertSet('patientSearchResults', []);
    });

    it('selectPatient accepts patient names containing quotes and backslashes', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist();
        $patient = bookingModalMakePatient($therapist);
        $patient->user->update(['first_name' => "Sean O'Brien", 'last_name' => 'Test\\Name']);

        $displayName = (($patient->user->fresh()?->fullName() ?? ''));

        actingAs($user);

        Livewire::test(AppointmentBookingModal::class)
            ->set('newPatient', "o'brien")
            ->call('selectPatient', $patient->id, $displayName)
            ->assertSet('selectedPatientId', $patient->id)
            ->assertSet('newPatient', $displayName)
            ->assertSet('patientSearchResults', []);
    });

    it('patientSearchResults resets when the slide-over opens', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist();
        $patient = bookingModalMakePatient($therapist);
        $patient->user->update(['first_name' => 'Aurelia', 'last_name' => 'Hawthorne']);

        actingAs($user);

        Livewire::test(AppointmentBookingModal::class)
            ->call('openPatientPicker')
            ->set('newPatient', 'aurelia')
            ->call('openSlideover')
            ->assertSet('patientSearchResults', [])
            ->assertSet('patientPickerOptions', [])
            ->assertSet('newPatient', '')
            ->assertSet('selectedPatientId', 0);
    });

    it('patientSearchResults resets when the slide-over closes', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist();
        $patient = bookingModalMakePatient($therapist);
        $patient->user->update(['first_name' => 'Aurelia', 'last_name' => 'Hawthorne']);

        actingAs($user);

        Livewire::test(AppointmentBookingModal::class)
            ->call('openPatientPicker')
            ->set('newPatient', 'aurelia')
            ->call('closeSlideover')
            ->assertSet('patientSearchResults', [])
            ->assertSet('patientPickerOptions', [])
            ->assertSet('newPatient', '')
            ->assertSet('selectedPatientId', 0);
    });

    it('invalidates the stat-card cache after a successful save', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist();
        $patient = bookingModalMakePatient($therapist);
        actingAs($user);

        // Seed every stat-card cache with an impossibly high stale value. The
        // DB has zero appointments, so after invalidateCache() runs Livewire's
        // re-render repopulates each key with the fresh count from the repo —
        // never the stale 999. If invalidateCache() did NOT fire, the cache
        // would still hold 999 on the next read.
        cache()->put("therapist:{$therapist->user_id}:appt_today_count", 999, 60);
        cache()->put("therapist:{$therapist->user_id}:appt_remaining_week", 999, 60);
        cache()->put("therapist:{$therapist->user_id}:appt_missed_week", 999, 60);
        cache()->put(\App\Domains\Appointments\Repositories\AppointmentRepository::thisWeekCountKey((int) $therapist->user_id), 999, 60);

        $this->mock(
            CreateAppointmentAction::class,
            fn (MockInterface $mock) => $mock->shouldReceive('execute')->once(),
        );

        Livewire::test(AppointmentBookingModal::class)
            ->call('openSlideover')
            ->set('selectedPatientId', $patient->id)
            ->set('newDate', '2026-06-10')
            ->set('newTimeHour', '2')
            ->set('newTimeMinute', '00')
            ->set('newTimePeriod', 'PM')
            ->set('newDuration', '45')
            ->set('newType', AppointmentType::Initial->value)
            ->call('saveAppointment');

        expect((int) cache()->get("therapist:{$therapist->user_id}:appt_today_count"))->toBe(0);
        expect((int) cache()->get("therapist:{$therapist->user_id}:appt_remaining_week"))->toBe(0);
        expect((int) cache()->get("therapist:{$therapist->user_id}:appt_missed_week"))->toBe(0);
        expect(cache()->has(\App\Domains\Appointments\Repositories\AppointmentRepository::thisWeekCountKey((int) $therapist->user_id)))->toBeFalse();
    });
    it('forgets the stat-card cache after a successful save so the page can reload fresh counts', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist();
        $patient = bookingModalMakePatient($therapist);
        actingAs($user);

        cache()->put("therapist:{$therapist->user_id}:appt_today_count", 999, 60);

        bookingModalMakeAppt($therapist, $patient, [
            'date' => '2026-05-27',
            'status' => AppointmentStatus::Scheduled->value,
        ]);

        $this->mock(
            CreateAppointmentAction::class,
            fn (MockInterface $mock) => $mock->shouldReceive('execute')->once(),
        );

        Livewire::test(AppointmentBookingModal::class)
            ->call('openSlideover')
            ->set('selectedPatientId', $patient->id)
            ->set('newDate', '2026-06-10')
            ->set('newTimeHour', '2')
            ->set('newTimeMinute', '00')
            ->set('newTimePeriod', 'PM')
            ->set('newDuration', '45')
            ->set('newType', AppointmentType::Initial->value)
            ->call('saveAppointment')
            ->assertDispatched('appointment-saved');

        expect(cache()->has("therapist:{$therapist->user_id}:appt_today_count"))->toBeFalse();

        // Page handleAppointmentSaved / first render reloads stats from DB.
        Livewire::test(\App\Filament\Physio\Pages\Appointments::class);
        expect((int) cache()->get("therapist:{$therapist->user_id}:appt_today_count"))->toBe(1);
    });
    it('returns the 4 PRD appointment-type labels', function (): void {
        [$user] = bookingModalMakeTherapist();
        actingAs($user);

        $component = Livewire::test(AppointmentBookingModal::class);
        expect($component->instance()->getAppointmentTypes())
            ->toBe(['Initial', 'Follow-up', 'Re-assessment', 'Discharge']);
    });

    it('returns duration min and max bounds', function (): void {
        [$user] = bookingModalMakeTherapist();
        actingAs($user);

        $component = Livewire::test(AppointmentBookingModal::class);
        expect($component->instance()->getDurationMin())->toBe(1);
        expect($component->instance()->getDurationMax())->toBe(480);
    });
    // ═════════════════════════════════════════════════════════════════════════════
    // Edit flow — openEdit + saveAppointment in edit mode
    // ═════════════════════════════════════════════════════════════════════════════

    describe('openEdit', function () {

        it('pre-fills every form field from the appointment row', function (): void {
            [$user, $therapist] = bookingModalMakeTherapist();
            $patient = bookingModalMakePatient($therapist);

            $appt = bookingModalMakeAppt($therapist, $patient, [
                'date' => '2026-06-10',
                'time' => '14:30:00',
                'duration' => 60,
                'type' => AppointmentType::Initial->value,
                'notes' => 'bring x-ray',
            ]);

            actingAs($user);

            Livewire::test(AppointmentBookingModal::class)
                ->call('openEdit', EncryptedId::encode($appt->id))
                ->assertSet('isEditing', true)
                ->assertSet('showSlideover', true)
                ->assertSet('showDetail', false)
                ->assertSet('detailApptId', 0)
                ->assertSet('newDate', '2026-06-10')
                ->assertSet('newTime', '14:30')
                ->assertSet('newDuration', '60')
                ->assertSet('newType', AppointmentType::Initial->value)
                ->assertSet('editingInjuryId', 0)
                ->assertSet('newNotes', 'bring x-ray');
        });

        it('stores editingApptId as an encrypted string and exposes the patient name', function (): void {
            [$user, $therapist] = bookingModalMakeTherapist();
            $patient = bookingModalMakePatient($therapist);
            $appt = bookingModalMakeAppt($therapist, $patient);
            $encrypted = EncryptedId::encode($appt->id);

            actingAs($user);

            $component = Livewire::test(AppointmentBookingModal::class)
                ->call('openEdit', $encrypted)
                ->assertSet('editingApptId', $encrypted);

            $name = $component->get('editingPatientName');
            expect($name)->not->toBeEmpty();
            expect($name)->toBe(bookingModalPatientDisplayName($patient->user->fresh()));
            expect($component->get('newPatient'))->toBe($name);
            expect($component->get('selectedPatientId'))->toBe((int) $patient->id);
        });

        it('opens a completed appointment for edit (record correction is allowed)', function (): void {
            // Terminal-status guard was intentionally removed: a therapist may
            // need to correct date/time/notes/type/patient on a completed/cancelled/
            // missed row after the fact. Status is never in the update payload.
            [$user, $therapist] = bookingModalMakeTherapist();
            $patient = bookingModalMakePatient($therapist);

            $appt = bookingModalMakeAppt($therapist, $patient, [
                'status' => AppointmentStatus::Completed->value,
            ]);

            actingAs($user);

            Livewire::test(AppointmentBookingModal::class)
                ->call('openEdit', EncryptedId::encode($appt->id))
                ->assertSet('isEditing', true)
                ->assertSet('showSlideover', true);
        });

        it('opens a missed appointment for edit', function (): void {
            [$user, $therapist] = bookingModalMakeTherapist();
            $patient = bookingModalMakePatient($therapist);

            $appt = bookingModalMakeAppt($therapist, $patient, [
                'status' => AppointmentStatus::Missed->value,
            ]);

            actingAs($user);

            Livewire::test(AppointmentBookingModal::class)
                ->call('openEdit', EncryptedId::encode($appt->id))
                ->assertSet('isEditing', true)
                ->assertSet('showSlideover', true);
        });

        it('opens a cancelled appointment for edit', function (): void {
            [$user, $therapist] = bookingModalMakeTherapist();
            $patient = bookingModalMakePatient($therapist);

            $appt = bookingModalMakeAppt($therapist, $patient, [
                'status' => AppointmentStatus::Cancelled->value,
            ]);

            actingAs($user);

            Livewire::test(AppointmentBookingModal::class)
                ->call('openEdit', EncryptedId::encode($appt->id))
                ->assertSet('isEditing', true)
                ->assertSet('showSlideover', true);
        });

        it('refuses to open another therapist appointment for edit', function (): void {
            [$user1] = bookingModalMakeTherapist();
            [, $therapist2] = bookingModalMakeTherapist();
            $foreignPatient = bookingModalMakePatient($therapist2);
            $foreignAppt = bookingModalMakeAppt($therapist2, $foreignPatient);

            actingAs($user1);

            Livewire::test(AppointmentBookingModal::class)
                ->call('openEdit', EncryptedId::encode($foreignAppt->id))
                ->assertSet('isEditing', false)
                ->assertSet('showSlideover', false)
                ->assertNotified(
                    Notification::make()
                        ->title('Appointment not found.')
                        ->danger()
                );
        });
    });

    describe('saveAppointment in edit mode', function () {

        it('calls AppointmentService with an UpdateAppointmentData DTO', function (): void {
            [$user, $therapist] = bookingModalMakeTherapist();
            $patient = bookingModalMakePatient($therapist);
            $appt = bookingModalMakeAppt($therapist, $patient);

            actingAs($user);

            // CreateAppointmentAction must never be called on the edit path.
            $this->mock(
                CreateAppointmentAction::class,
                fn (MockInterface $mock) => $mock->shouldNotReceive('execute'),
            );

            Livewire::test(AppointmentBookingModal::class)
                ->call('openEdit', EncryptedId::encode($appt->id))
                ->set('newDate', '2026-07-01')
                ->set('newTimeHour', '11')
                ->set('newTimeMinute', '30')
                ->set('newTimePeriod', 'AM')
                ->set('newDuration', '90')
                ->set('newType', AppointmentType::ReAssessment->value)
                ->set('newNotes', '  updated note  ')
                ->call('saveAppointment')
                ->assertSet('showSlideover', false)
                ->assertSet('isEditing', false)
                ->assertSet('editingApptId', '')
                ->assertNotified();

            $fresh = $appt->fresh();
            expect($fresh->date->format('Y-m-d'))->toBe('2026-07-01')
                ->and(substr((string) $fresh->time, 0, 5))->toBe('11:30')
                ->and((int) $fresh->duration)->toBe(90)
                ->and($fresh->type)->toBe(AppointmentType::ReAssessment)
                ->and($fresh->notes)->toBe('updated note')
                ->and((int) $fresh->patient_id)->toBe((int) $appt->patient_id);
        });

        it('changes patient_id when saving an edit with another owned patient', function (): void {
            [$user, $therapist] = bookingModalMakeTherapist();
            $patient = bookingModalMakePatient($therapist);
            $otherPatient = bookingModalMakePatient($therapist);
            $appt = bookingModalMakeAppt($therapist, $patient);

            actingAs($user);

            $otherName = bookingModalPatientDisplayName($otherPatient->user->fresh());

            Livewire::test(AppointmentBookingModal::class)
                ->call('openEdit', EncryptedId::encode($appt->id))
                ->set('newDate', '2026-07-15')
                ->set('newTimeHour', '9')
                ->set('newTimeMinute', '00')
                ->set('newTimePeriod', 'AM')
                ->set('newDuration', '45')
                ->set('newType', AppointmentType::FollowUp->value)
                ->set('selectedPatientLabel', $otherName)
                ->set('newPatient', $otherName)
                ->set('selectedPatientId', $otherPatient->id)
                ->call('saveAppointment');

            $fresh = $appt->fresh();
            expect((int) $fresh->patient_id)->toBe((int) $otherPatient->id)
                ->and($fresh->guest_patient_name)->toBeNull();
        });

        it('rejects a foreign patient id when saving an edit', function (): void {
            [$user, $therapist] = bookingModalMakeTherapist();
            $patient = bookingModalMakePatient($therapist);
            $appt = bookingModalMakeAppt($therapist, $patient);
            $originalPatientId = $appt->patient_id;

            actingAs($user);

            Livewire::test(AppointmentBookingModal::class)
                ->call('openEdit', EncryptedId::encode($appt->id))
                ->set('selectedPatientId', 999_999)
                ->call('saveAppointment')
                ->assertNotified();

            expect((int) $appt->fresh()->patient_id)->toBe((int) $originalPatientId);
        });

        it('reassigns the patient through submitEditAppointmentFromClient', function (): void {
            [$user, $therapist] = bookingModalMakeTherapist();
            $patient = bookingModalMakePatient($therapist);
            $otherPatient = bookingModalMakePatient($therapist);
            $appt = bookingModalMakeAppt($therapist, $patient, [
                'date' => '2026-07-15',
                'time' => '09:00:00',
            ]);

            actingAs($user);

            $otherName = bookingModalPatientDisplayName($otherPatient->user->fresh());

            Livewire::test(AppointmentBookingModal::class)
                ->call('submitEditAppointmentFromClient', EncryptedId::encode($appt->id), [
                    'newDate' => '2026-07-15',
                    'newTimeHour' => '9',
                    'newTimeMinute' => '00',
                    'newTimePeriod' => 'AM',
                    'newDuration' => '45',
                    'newType' => AppointmentType::FollowUp->value,
                    'newLocationType' => AppointmentLocationType::Clinic->value,
                    'newTherapistLocationId' => (string) $therapist->locations()->first()->id,
                    'newNotes' => '',
                    'newPatient' => $otherName,
                    'selectedPatientId' => (int) $otherPatient->id,
                    'selectedPatientLabel' => $otherName,
                    'injuryId' => 0,
                    'originalPatientId' => (int) $patient->id,
                ])
                ->assertSet('isEditing', false);

            expect((int) $appt->fresh()->patient_id)->toBe((int) $otherPatient->id);
        });

        it('allows saving corrections on a completed appointment', function (): void {
            [$user, $therapist] = bookingModalMakeTherapist();
            $patient = bookingModalMakePatient($therapist);
            $appt = bookingModalMakeAppt($therapist, $patient, [
                'status' => AppointmentStatus::Completed->value,
                'notes' => 'original',
            ]);

            actingAs($user);

            Livewire::test(AppointmentBookingModal::class)
                ->call('openEdit', EncryptedId::encode($appt->id))
                ->set('newNotes', 'corrected note')
                ->call('saveAppointment')
                ->assertDispatched('appointment-saved')
                ->assertNotified();

            expect($appt->fresh()->notes)->toBe('corrected note');
        });

        it('still works in create mode after the page was previously used for an edit', function (): void {
            [$user, $therapist] = bookingModalMakeTherapist();
            $patient = bookingModalMakePatient($therapist);

            actingAs($user);

            $this->mock(
                CreateAppointmentAction::class,
                fn (MockInterface $mock) => $mock->shouldReceive('execute')->once(),
            );

            Livewire::test(AppointmentBookingModal::class)
                // The page mounts in create mode — confirm explicitly.
                ->assertSet('isEditing', false)
                ->call('openSlideover')
                ->set('selectedPatientId', $patient->id)
                ->set('newDate', '2026-08-01')
                ->set('newTimeHour', '10')
                ->set('newTimeMinute', '00')
                ->set('newTimePeriod', 'AM')
                ->set('newDuration', '45')
                ->set('newType', AppointmentType::Initial->value)
                ->call('saveAppointment')
                ->assertNotified();
        });
    });

    // ═════════════════════════════════════════════════════════════════════════════
    // Blade rendering — patient field swap on isEditing
    // ═════════════════════════════════════════════════════════════════════════════

    it('renders the patient picker when editing and still uses the edit labels', function (): void {
        [$user, $therapist] = bookingModalMakeTherapist();
        $patient = bookingModalMakePatient($therapist);
        $appt = bookingModalMakeAppt($therapist, $patient);

        actingAs($user);

        $component = Livewire::test(AppointmentBookingModal::class)
            ->call('openEdit', EncryptedId::encode($appt->id))
            ->assertSee('Edit appointment')
            ->assertSee('Save changes')
            ->assertSeeHtml('id="appt-patient"')
            ->assertSeeHtml('appt-patient-picker')
            ->assertDontSee('Patient cannot be changed on an existing appointment.');

        $patientName = bookingModalPatientDisplayName($patient->user->fresh());

        expect($patientName)->not->toBeEmpty();
        $component->assertSee($patientName);
    });

    it('renders the patient dropdown and create label when not editing', function (): void {
        [$user] = bookingModalMakeTherapist();
        actingAs($user);

        Livewire::test(AppointmentBookingModal::class)
            ->call('openSlideover')
            ->assertSet('isEditing', false)
            ->assertSee('New appointment')
            ->assertSee('Save appointment')
            ->assertSeeHtml('id="appt-patient"')
            ->assertDontSee('Patient cannot be changed on an existing appointment.');
    });
    // ═════════════════════════════════════════════════════════════════════════════
    // Quick-add slide-over from the month grid
    // ═════════════════════════════════════════════════════════════════════════════

    describe('openSlideoverForDate', function () {

        it('opens the slide-over with the date pre-filled and form defaults reset', function (): void {
            [$user] = bookingModalMakeTherapist();
            actingAs($user);

            Livewire::test(AppointmentBookingModal::class)
                ->set('newPatient', 'stale-text')
                ->set('selectedPatientId', 99)
                ->set('newNotes', 'stale notes')
                ->call('openSlideoverForDate', '2026-05-30')
                ->assertSet('showSlideover', true)
                ->assertSet('newDate', '2026-05-30')
                ->assertSet('newTime', '09:00')
                ->assertSet('newDuration', '45')
                ->assertSet('newType', AppointmentType::FollowUp->value)
                ->assertSet('newPatient', '')
                ->assertSet('selectedPatientId', 0)
                ->assertSet('editingInjuryId', 0)
                ->assertSet('newNotes', '')
                ->assertSet('isEditing', false);
        });

        it('leaves the page in create mode after opening for a date', function (): void {
            // isEditing / editingApptId are #[Locked] — they can never be set
            // by the client, only by `openEdit`. So the contract this test pins
            // is: re-opening the slide-over for a date keeps the create-mode
            // flags pristine even if a previous edit cycle left state in flux.
            [$user] = bookingModalMakeTherapist();
            actingAs($user);

            Livewire::test(AppointmentBookingModal::class)
                ->call('openSlideoverForDate', '2026-06-01')
                ->assertSet('isEditing', false)
                ->assertSet('editingApptId', '')
                ->assertSet('newDate', '2026-06-01')
                ->assertSet('showSlideover', true);
        });

        it('silently rejects malformed dates without opening the slide-over', function (): void {
            [$user] = bookingModalMakeTherapist();
            actingAs($user);

            Livewire::test(AppointmentBookingModal::class)
                ->call('openSlideoverForDate', 'not-a-date')
                ->assertSet('showSlideover', false);
        });
    });

});
