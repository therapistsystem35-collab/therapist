<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Actions\UpdateTherapistTimezoneAction;
use App\Domains\Therapists\DTO\UpdateTherapistTimezoneData;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Validation\ValidationException;

it('writes only the therapist profile timezone and leaves appointments untouched', function (): void {
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->create([
        'user_id' => $user->id,
        'timezone' => 'Asia/Beirut',
    ]);
    $patientUser = User::factory()->patient()->create();
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $user->id,
    ]);
    $appointment = AppointmentSchedule::query()->create([
        'therapist_id' => $user->id,
        'patient_id' => $patient->id,
        'date' => now()->addDay()->toDateString(),
        'time' => '10:00:00',
        'timezone' => 'Asia/Beirut',
        'duration' => 45,
        'type' => AppointmentType::FollowUp->value,
        'status' => AppointmentStatus::Scheduled->value,
    ]);

    $updated = app(UpdateTherapistTimezoneAction::class)->execute(new UpdateTherapistTimezoneData(
        therapistUserId: (int) $user->id,
        timezone: 'America/Toronto',
    ));

    expect($updated->timezone)->toBe('America/Toronto')
        ->and($profile->fresh()->timezone)->toBe('America/Toronto')
        ->and($appointment->fresh()->timezone)->toBe('Asia/Beirut');

    $audit = AuditLog::query()->where('action', 'therapist.timezone_updated')->sole();

    expect($audit->old_values)->toMatchArray(['timezone' => 'Asia/Beirut'])
        ->and($audit->new_values)->toMatchArray(['timezone' => 'America/Toronto']);
});

it('does not audit when the timezone is unchanged', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->create([
        'user_id' => $user->id,
        'timezone' => 'Asia/Beirut',
    ]);

    app(UpdateTherapistTimezoneAction::class)->execute(new UpdateTherapistTimezoneData(
        therapistUserId: (int) $user->id,
        timezone: 'Asia/Beirut',
    ));

    expect(AuditLog::query()->where('action', 'therapist.timezone_updated')->exists())->toBeFalse();
});

it('rejects an invalid timezone', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->create([
        'user_id' => $user->id,
        'timezone' => 'Asia/Beirut',
    ]);

    expect(fn () => app(UpdateTherapistTimezoneAction::class)->execute(new UpdateTherapistTimezoneData(
        therapistUserId: (int) $user->id,
        timezone: 'Not/ARealZone',
    )))->toThrow(ValidationException::class);
});

it('accepts any country IANA timezone', function (): void {
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->create([
        'user_id' => $user->id,
        'timezone' => 'Asia/Beirut',
    ]);

    $updated = app(UpdateTherapistTimezoneAction::class)->execute(new UpdateTherapistTimezoneData(
        therapistUserId: (int) $user->id,
        timezone: 'Pacific/Auckland',
    ));

    expect($updated->timezone)->toBe('Pacific/Auckland')
        ->and($profile->fresh()->timezone)->toBe('Pacific/Auckland');
});
