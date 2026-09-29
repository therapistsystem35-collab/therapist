<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Support\AppointmentDetailPayload;

// This file lives outside the Feature, Unit/Domains and Unit/Core paths that
// tests/Pest.php binds RefreshDatabase to, so the rows it creates would commit
// and leak into every later run's count assertions. Bind the trait explicitly.
uses(Tests\TestCase::class, Illuminate\Foundation\Testing\RefreshDatabase::class);

it('keeps appointment time labels free of timezone abbreviations', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $patientUser = User::factory()->patient()->create([
        'first_name' => 'Ahmad',
        'last_name' => 'Khoury',
    ]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->user_id,
    ]);

    $beirut = AppointmentSchedule::query()->create([
        'therapist_id' => $therapist->user_id,
        'patient_id' => $patient->id,
        'date' => '2026-09-12',
        'time' => '09:00:00',
        'timezone' => 'Asia/Beirut',
        'duration' => 45,
        'type' => AppointmentType::FollowUp->value,
        'location_type' => 'clinic',
        'status' => AppointmentStatus::Scheduled->value,
    ]);
    $toronto = AppointmentSchedule::query()->create([
        'therapist_id' => $therapist->user_id,
        'patient_id' => $patient->id,
        'date' => '2026-01-15',
        'time' => '09:00:00',
        'timezone' => 'America/Toronto',
        'duration' => 45,
        'type' => AppointmentType::FollowUp->value,
        'location_type' => 'clinic',
        'status' => AppointmentStatus::Scheduled->value,
    ]);

    $beirutPayload = AppointmentDetailPayload::fromModel(
        $beirut->load('patient.user'),
        currentPracticeTimezone: 'Asia/Beirut',
    );
    $torontoPayload = AppointmentDetailPayload::fromModel(
        $toronto->load('patient.user'),
        currentPracticeTimezone: 'Asia/Beirut',
    );

    expect($beirutPayload['timeLabel'])->toBe('9:00 AM')
        ->and($beirutPayload['timezoneAbbreviation'])->toBe('EEST')
        ->and($beirutPayload['timezoneLabel'])->toBe('Beirut Time (EEST)')
        ->and($beirutPayload['timezoneIana'])->toBe('Asia/Beirut')
        ->and($beirutPayload['timezoneFriendlyName'])->toBe('Beirut Time')
        ->and($beirutPayload['timezoneMismatchNote'])->toBeNull()
        ->and($torontoPayload['timeLabel'])->toBe('9:00 AM')
        ->and($torontoPayload['timezoneAbbreviation'])->toBe('EST')
        ->and($torontoPayload['timezoneFriendlyName'])->toBe('Eastern Time')
        ->and($torontoPayload['timezoneMismatchNote'])->toBe(
            'Booked in Eastern Time — your practice is now set to Beirut Time.',
        );
});

it('surfaces a mismatch note when the captured zone differs from the current practice zone', function (): void {
    $therapist = TherapistProfile::factory()->create([
        'timezone' => 'Africa/Freetown',
    ]);
    $patientUser = User::factory()->patient()->create();
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->user_id,
    ]);

    $appointment = AppointmentSchedule::query()->create([
        'therapist_id' => $therapist->user_id,
        'patient_id' => $patient->id,
        'date' => '2026-09-12',
        'time' => '09:00:00',
        'timezone' => 'Asia/Beirut',
        'duration' => 45,
        'type' => AppointmentType::FollowUp->value,
        'location_type' => 'clinic',
        'status' => AppointmentStatus::Scheduled->value,
    ]);

    $payload = AppointmentDetailPayload::fromModel(
        $appointment->load('patient.user'),
        currentPracticeTimezone: 'Africa/Freetown',
    );

    expect($payload['timezoneFriendlyName'])->toBe('Beirut Time')
        ->and($payload['timezoneMismatchNote'])->toBe(
            'Booked in Beirut Time — your practice is now set to Freetown.',
        );
});
