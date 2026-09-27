<?php

declare(strict_types=1);

use App\Domains\Appointments\Actions\ResolveAppointmentPatientSelectionAction;
use App\Domains\Appointments\DTO\ResolveAppointmentPatientSelectionData;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Validation\ValidationException;

it('returns owned patient when selected by id', function (): void {
    $user = User::factory()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $user->id]);
    $patientUser = User::factory()->create([
        'first_name' => 'Ada',
        'last_name' => 'Lovelace',
    ]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->user_id,
    ]);

    $resolved = app(ResolveAppointmentPatientSelectionAction::class)->execute(
        new ResolveAppointmentPatientSelectionData(
            therapistId: (int) $therapist->user_id,
            selectedPatientId: (int) $patient->id,
            typedGuestName: '',
        ),
    );

    expect($resolved->patientNotFound)->toBeFalse()
        ->and($resolved->patientId)->toBe((int) $patient->id)
        ->and($resolved->guestPatientName)->toBeNull()
        ->and($resolved->autoLinkedFromTypedName)->toBeFalse();
});

it('auto-links an exact owned full name typed as guest', function (): void {
    $user = User::factory()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $user->id]);
    $patientUser = User::factory()->create([
        'first_name' => 'Ada',
        'middle_name' => null,
        'last_name' => 'Lovelace',
    ]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->user_id,
    ]);

    $resolved = app(ResolveAppointmentPatientSelectionAction::class)->execute(
        new ResolveAppointmentPatientSelectionData(
            therapistId: (int) $therapist->user_id,
            selectedPatientId: 0,
            typedGuestName: 'Ada Lovelace',
        ),
    );

    expect($resolved->patientId)->toBe((int) $patient->id)
        ->and($resolved->autoLinkedFromTypedName)->toBeTrue()
        ->and($resolved->guestPatientName)->toBeNull();
});

it('keeps unknown typed names as guests', function (): void {
    $user = User::factory()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $user->id]);

    $resolved = app(ResolveAppointmentPatientSelectionAction::class)->execute(
        new ResolveAppointmentPatientSelectionData(
            therapistId: (int) $therapist->user_id,
            selectedPatientId: 0,
            typedGuestName: 'Walk In Guest',
        ),
    );

    expect($resolved->patientId)->toBeNull()
        ->and($resolved->guestPatientName)->toBe('Walk In Guest')
        ->and($resolved->autoLinkedFromTypedName)->toBeFalse();
});

it('throws when typed name matches multiple owned patients', function (): void {
    $user = User::factory()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $user->id]);

    foreach (range(1, 2) as $_) {
        $patientUser = User::factory()->create([
            'first_name' => 'Sam',
            'middle_name' => null,
            'last_name' => 'Same',
        ]);
        Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $therapist->user_id,
        ]);
    }

    app(ResolveAppointmentPatientSelectionAction::class)->execute(
        new ResolveAppointmentPatientSelectionData(
            therapistId: (int) $therapist->user_id,
            selectedPatientId: 0,
            typedGuestName: 'Sam Same',
        ),
    );
})->throws(ValidationException::class);
