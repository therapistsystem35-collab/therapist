<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Actions\UpdateTherapistTimezoneAction;
use App\Domains\Therapists\DTO\UpdateTherapistTimezoneData;
use App\Domains\Therapists\Events\TherapistTimezoneChanged;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

it('writes only the therapist profile timezone, leaves appointment rows untouched and re-arms their reminders', function (): void {
    Queue::fake();
    Carbon::setTestNow(Carbon::create(2026, 7, 20, 10, 0, 0, 'Asia/Beirut'));
    $user = User::factory()->therapist()->create();
    assignTherapistBasicAutomationPlan($user);
    $profile = TherapistProfile::factory()->create([
        'user_id' => $user->id,
        'timezone' => 'Asia/Beirut',
    ]);
    $patientUser = User::factory()->patient()->create();
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $user->id,
    ]);
    $oldJobId = (string) Str::uuid();
    $appointment = AppointmentSchedule::query()->create([
        'therapist_id' => $user->id,
        'patient_id' => $patient->id,
        'date' => '2026-07-22',
        'time' => '10:00:00',
        'timezone' => 'Asia/Beirut',
        'duration' => 45,
        'type' => AppointmentType::FollowUp->value,
        'status' => AppointmentStatus::Scheduled->value,
        'reminder_job_id' => $oldJobId,
    ]);

    $updated = app(UpdateTherapistTimezoneAction::class)->execute(new UpdateTherapistTimezoneData(
        therapistUserId: (int) $user->id,
        timezone: 'America/Toronto',
    ));

    $fresh = $appointment->fresh();

    expect($updated->timezone)->toBe('America/Toronto')
        ->and($profile->fresh()->timezone)->toBe('America/Toronto')
        ->and($fresh->timezone)->toBe('Asia/Beirut')
        ->and($fresh->date->toDateString())->toBe('2026-07-22')
        ->and(substr((string) $fresh->time, 0, 8))->toBe('10:00:00')
        ->and($fresh->reminder_job_id)->not->toBeNull()
        ->and($fresh->reminder_job_id)->not->toBe($oldJobId);

    // 10:00 in Toronto (EDT, -4) on 22 Jul is 14:00Z; the reminder goes 24 hours earlier.
    Queue::assertPushed(SendAppointmentReminderJob::class, fn (SendAppointmentReminderJob $job): bool => $job->jobId === $fresh->reminder_job_id
        && Carbon::instance($job->delay)->utc()->toDateTimeString() === '2026-07-21 14:00:00');

    $audit = AuditLog::query()->where('action', 'therapist.timezone_updated')->sole();

    expect($audit->old_values)->toMatchArray(['timezone' => 'Asia/Beirut'])
        ->and($audit->new_values)->toMatchArray(['timezone' => 'America/Toronto']);

    Carbon::setTestNow();
});

it('announces the change so appointments can re-arm', function (): void {
    Event::fake([TherapistTimezoneChanged::class]);
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->create([
        'user_id' => $user->id,
        'timezone' => 'Asia/Beirut',
    ]);

    app(UpdateTherapistTimezoneAction::class)->execute(new UpdateTherapistTimezoneData(
        therapistUserId: (int) $user->id,
        timezone: 'Africa/Freetown',
    ));

    Event::assertDispatched(TherapistTimezoneChanged::class, fn (TherapistTimezoneChanged $event): bool => $event->therapistUserId === $user->id
        && $event->previousTimezone === 'Asia/Beirut'
        && $event->timezone === 'Africa/Freetown'
        && $event->actorId === $user->id);
});

it('re-triggers the re-arm without writing or auditing when the zone is re-saved unchanged', function (): void {
    Event::fake([TherapistTimezoneChanged::class]);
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
    Event::assertDispatched(TherapistTimezoneChanged::class, fn (TherapistTimezoneChanged $event): bool => $event->previousTimezone === 'Asia/Beirut'
        && $event->timezone === 'Asia/Beirut');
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
