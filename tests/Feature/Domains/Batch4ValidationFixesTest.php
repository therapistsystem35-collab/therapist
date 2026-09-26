<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Actions\CreateAppointmentAction;
use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Exceptions\InvalidAppointmentDataException;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Appointments\Support\AppointmentFieldGuard;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\AppointmentBookingModal;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use Carbon\Carbon;
use Livewire\Livewire;
use Mockery\MockInterface;
use Symfony\Component\HttpKernel\Exception\HttpException;

function batch4MakeTherapist(): array
{
    $user = User::factory()->therapist()->create();
    $therapist = TherapistProfile::factory()->physicalTherapist()->withDefaultLocation()->create(['user_id' => $user->id]);

    return [$user, $therapist];
}

function batch4MakePatient(TherapistProfile $therapist): Patient
{
    return Patient::factory()->create([
        'user_id' => User::factory()->patient()->create()->id,
        'therapist_id' => $therapist->user_id,
    ]);
}

describe('Batch 4 - AppointmentFieldGuard domain guards', function (): void {
    beforeEach(function (): void {
        Carbon::setTestNow(Carbon::create(2026, 6, 1, 10, 0, 0));
    });

    afterEach(function (): void {
        Carbon::setTestNow();
    });

    it('rejects duration 0 via CreateAppointmentAction', function (): void {
        [, $therapist] = batch4MakeTherapist();
        $patient = batch4MakePatient($therapist);

        $dto = new CreateAppointmentData(
            therapistId: $therapist->user_id,
            patientId: $patient->id,
            guestPatientName: null,
            date: '2026-06-10',
            time: '10:00:00',
            duration: 0,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect(fn () => app(CreateAppointmentAction::class)->execute($dto))
            ->toThrow(InvalidAppointmentDataException::class, 'Duration must be between');
    });

    it('rejects duration 999 via CreateAppointmentAction', function (): void {
        [, $therapist] = batch4MakeTherapist();
        $patient = batch4MakePatient($therapist);

        $dto = new CreateAppointmentData(
            therapistId: $therapist->user_id,
            patientId: $patient->id,
            guestPatientName: null,
            date: '2026-06-10',
            time: '10:00:00',
            duration: 999,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect(fn () => app(CreateAppointmentAction::class)->execute($dto))
            ->toThrow(InvalidAppointmentDataException::class, 'Duration must be between');
    });

    it('rejects both patientId and guestPatientName via CreateAppointmentAction', function (): void {
        [, $therapist] = batch4MakeTherapist();
        $patient = batch4MakePatient($therapist);

        $dto = new CreateAppointmentData(
            therapistId: $therapist->user_id,
            patientId: $patient->id,
            guestPatientName: 'Walk-In Guest',
            date: '2026-06-10',
            time: '10:00:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect(fn () => app(CreateAppointmentAction::class)->execute($dto))
            ->toThrow(InvalidAppointmentDataException::class, 'not both');
    });

    it('still rejects neither patient nor guest with HTTP 422', function (): void {
        [, $therapist] = batch4MakeTherapist();

        $dto = new CreateAppointmentData(
            therapistId: $therapist->user_id,
            patientId: null,
            guestPatientName: null,
            date: '2026-06-10',
            time: '10:00:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect(fn () => app(CreateAppointmentAction::class)->execute($dto))
            ->toThrow(HttpException::class);
    });

    it('rejects guest_patient_name over 150 characters via CreateAppointmentAction', function (): void {
        [, $therapist] = batch4MakeTherapist();

        $dto = new CreateAppointmentData(
            therapistId: $therapist->user_id,
            patientId: null,
            guestPatientName: str_repeat('A', 151),
            date: '2026-06-10',
            time: '10:00:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect(fn () => app(CreateAppointmentAction::class)->execute($dto))
            ->toThrow(InvalidAppointmentDataException::class, '150 characters');
    });

    it('rejects duration 999 via AppointmentService::update', function (): void {
        [, $therapist] = batch4MakeTherapist();
        $patient = batch4MakePatient($therapist);

        $appt = AppointmentSchedule::create([
            'therapist_id' => $therapist->user_id,
            'patient_id' => $patient->id,
            'date' => '2026-06-10',
            'time' => '10:00:00',
            'duration' => 45,
            'type' => AppointmentType::FollowUp->value,
            'status' => 'scheduled',
        ]);

        $dto = new UpdateAppointmentData(
            appointmentId: (int) $appt->id,
            date: '2026-06-15',
            time: '11:00:00',
            duration: 999,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect(fn () => app(AppointmentService::class)->update($dto, $therapist->user_id))
            ->toThrow(InvalidAppointmentDataException::class, 'Duration must be between');
    });
});

describe('Batch 4 - calendar walk-in trim and guest name', function (): void {
    beforeEach(function (): void {
        Carbon::setTestNow(Carbon::create(2026, 5, 27, 12, 0, 0));
    });

    afterEach(function (): void {
        Carbon::setTestNow();
    });

    it('rejects whitespace-only newPatient at Livewire with a field error', function (): void {
        [$user] = batch4MakeTherapist();
        $this->actingAs($user);

        Livewire::test(AppointmentBookingModal::class)
            ->call('openSlideover')
            ->set('newPatient', '  ')
            ->set('newDate', '2026-06-10')
            ->call('saveAppointment')
            ->assertNotified();
    });

    it('rejects guest name over 150 characters on calendar create', function (): void {
        [$user] = batch4MakeTherapist();
        $this->actingAs($user);

        Livewire::test(AppointmentBookingModal::class)
            ->call('openSlideover')
            ->set('newPatient', str_repeat('A', 151))
            ->set('newDate', '2026-06-10')
            ->call('saveAppointment')
            ->assertNotified();
    });
});

describe('Batch 4 - create with past dates allowed', function (): void {
    beforeEach(function (): void {
        Carbon::setTestNow(Carbon::create(2026, 5, 27, 12, 0, 0));
    });

    afterEach(function (): void {
        Carbon::setTestNow();
    });

    it('allows a past newDate on calendar create', function (): void {
        [$user, $therapist] = batch4MakeTherapist();
        $patient = batch4MakePatient($therapist);
        $this->actingAs($user);

        $this->mock(
            CreateAppointmentAction::class,
            function (MockInterface $mock) use ($therapist, $patient): void {
                $mock->shouldReceive('execute')
                    ->once()
                    ->withArgs(fn (CreateAppointmentData $data): bool => $data->therapistId === $therapist->user_id
                        && $data->patientId === $patient->id
                        && $data->date === '2026-05-20');
            },
        );

        Livewire::test(AppointmentBookingModal::class)
            ->call('openSlideover')
            ->set('selectedPatientId', $patient->id)
            ->set('newDate', '2026-05-20')
            ->call('saveAppointment')
            ->assertHasNoErrors()
            ->assertNotified();
    });

    it('allows a past create date from the month-cell entry point', function (): void {
        [$user, $therapist] = batch4MakeTherapist();
        $patient = batch4MakePatient($therapist);
        $this->actingAs($user);

        $this->mock(
            CreateAppointmentAction::class,
            function (MockInterface $mock) use ($patient): void {
                $mock->shouldReceive('execute')
                    ->once()
                    ->withArgs(fn (CreateAppointmentData $data): bool => $data->patientId === $patient->id
                        && $data->date === '2026-05-20');
            },
        );

        Livewire::test(AppointmentBookingModal::class)
            ->call('openSlideoverForDate', '2026-05-20')
            ->set('selectedPatientId', $patient->id)
            ->call('saveAppointment')
            ->assertHasNoErrors()
            ->assertNotified();
    });

    it('allows a past newDate when editing an existing appointment', function (): void {
        [$user, $therapist] = batch4MakeTherapist();
        $patient = batch4MakePatient($therapist);

        $appt = AppointmentSchedule::create([
            'therapist_id' => $therapist->user_id,
            'patient_id' => $patient->id,
            'date' => '2026-06-10',
            'time' => '14:30:00',
            'duration' => 60,
            'type' => AppointmentType::Initial->value,
            'status' => 'scheduled',
        ]);

        $this->actingAs($user);

        Livewire::test(AppointmentBookingModal::class)
            ->call('openEdit', EncryptedId::encode($appt->id))
            ->set('newDate', '2026-05-20')
            ->call('saveAppointment')
            ->assertHasNoErrors();

        expect($appt->fresh()->date->format('Y-m-d'))->toBe('2026-05-20');
    });
});

describe('Batch 4 - PatientProfile saveBooking rules', function (): void {
    beforeEach(function (): void {
        Carbon::setTestNow(Carbon::create(2026, 6, 1, 10, 0, 0));
    });

    afterEach(function (): void {
        Carbon::setTestNow();
    });

    it('rejects duration 999 on profile booking', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->withDefaultLocation()->create(['user_id' => $user->id]);
        $patient = makePatient((int) $user->id);
        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode($patient->id)])
            ->test(PatientProfile::class)
            ->call('openBookingPanel')
            ->set('bookingDate', '2026-06-10')
            ->set('bookingTime', '10:00')
            ->set('bookingDuration', '999')
            ->call('saveBooking')
            ->assertNotified();
    });

    it('rejects malformed bookingTime on profile booking', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->withDefaultLocation()->create(['user_id' => $user->id]);
        $patient = makePatient((int) $user->id);
        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode($patient->id)])
            ->test(PatientProfile::class)
            ->call('openBookingPanel')
            ->set('bookingDate', '2026-06-10')
            ->set('bookingTimePeriod', 'XX')
            ->call('saveBooking')
            ->assertNotified();
    });

    it('allows a past bookingDate on profile create', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->withDefaultLocation()->create(['user_id' => $user->id]);
        $patient = makePatient((int) $user->id);
        $this->actingAs($user);

        $this->mock(
            CreateAppointmentAction::class,
            function (MockInterface $mock) use ($patient): void {
                $mock->shouldReceive('execute')
                    ->once()
                    ->withArgs(fn (CreateAppointmentData $data): bool => $data->patientId === $patient->id
                        && $data->date === '2026-05-20');
            },
        );

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode($patient->id)])
            ->test(PatientProfile::class)
            ->call('openBookingPanel')
            ->set('bookingDate', '2026-05-20')
            ->set('bookingTime', '10:00')
            ->call('saveBooking')
            ->assertHasNoErrors()
            ->assertNotified();
    });
});

describe('Batch 4 - shared duration constants', function (): void {
    it('exposes duration bounds used by calendar and profile paths', function (): void {
        expect(AppointmentFieldGuard::DURATION_MIN)->toBe(1)
            ->and(AppointmentFieldGuard::DURATION_MAX)->toBe(480)
            ->and(AppointmentFieldGuard::GUEST_NAME_MAX)->toBe(150)
            ->and(AppointmentFieldGuard::NOTES_MAX)->toBe(5000);
    });
});
