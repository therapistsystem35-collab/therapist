<?php

declare(strict_types=1);

use App\Console\Commands\SendFixedTimeAppointmentRemindersCommand;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Enums\ReminderMode;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut'));
    config(['app.timezone' => 'Asia/Beirut']);
    Queue::fake();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('queues todays linked unsent scheduled appointments for therapists whose reminder_time matches now', function (): void {
    [$therapist, $profile] = reminderTherapist();
    $profile->forceFill([
        'reminder_mode' => ReminderMode::FixedTime,
        'reminder_time' => '10:00:00',
    ])->save();
    $patient = reminderPatient($therapist);

    $today = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-22',
        'time' => '15:00:00',
        'reminder_job_id' => null,
        'reminder_sent_at' => null,
    ]);

    $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)
        ->assertSuccessful();

    $fresh = $today->fresh();
    expect($fresh->reminder_job_id)->not->toBeNull()
        ->and($fresh->reminder_sent_at)->toBeNull();

    Queue::assertPushed(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use ($fresh): bool {
        return $job->appointmentId === $fresh->id
            && $job->jobId === $fresh->reminder_job_id
            && $job->afterCommit === true;
    });

    $armed = AuditLog::query()->where('action', 'reminder.armed')->sole();
    expect($armed->new_values['trigger'] ?? null)->toBe('fixed_time_batch')
        ->and($armed->new_values['appointment_id'] ?? null)->toBe($today->id);
});

it('ignores fixed-time therapists whose reminder_time does not match the current minute', function (): void {
    [$therapist, $profile] = reminderTherapist();
    $profile->forceFill([
        'reminder_mode' => ReminderMode::FixedTime,
        'reminder_time' => '11:00:00',
    ])->save();
    $patient = reminderPatient($therapist);

    $today = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-22',
        'time' => '15:00:00',
    ]);

    $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)
        ->assertSuccessful();

    expect($today->fresh()->reminder_job_id)->toBeNull();
    Queue::assertNotPushed(SendAppointmentReminderJob::class);
});

it('excludes walk-ins already-sent and appointments more than 24 hours out from the batch query', function (): void {
    [$therapist, $profile] = reminderTherapist();
    $profile->forceFill([
        'reminder_mode' => ReminderMode::FixedTime,
        'reminder_time' => '10:00:30',
    ])->save();
    $patient = reminderPatient($therapist);

    $linkedToday = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-22',
        'time' => '16:00:00',
    ]);

    $walkIn = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-22',
        'time' => '17:00:00',
        'patient_id' => null,
        'guest_patient_name' => 'Walk In',
    ]);

    $sentToken = (string) Str::uuid();
    $alreadySent = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-22',
        'time' => '18:00:00',
        'reminder_job_id' => $sentToken,
        'reminder_sent_at' => now()->subHour(),
    ]);

    $beyondWindow = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-23',
        'time' => '16:00:00',
    ]);

    $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)
        ->assertSuccessful();

    expect($linkedToday->fresh()->reminder_job_id)->not->toBeNull()
        ->and($walkIn->fresh()->reminder_job_id)->toBeNull()
        ->and($alreadySent->fresh()->reminder_job_id)->toBe($sentToken)
        ->and($alreadySent->fresh()->reminder_sent_at)->not->toBeNull()
        ->and($beyondWindow->fresh()->reminder_job_id)->toBeNull();

    Queue::assertPushed(SendAppointmentReminderJob::class, 1);
    Queue::assertPushed(SendAppointmentReminderJob::class, fn (SendAppointmentReminderJob $job): bool => $job->appointmentId === $linkedToday->id);
});

it('queues a tomorrow-dated appointment whose start is within 24 hours at the evening fixed-time batch', function (): void {
    Carbon::setTestNow(Carbon::create(2026, 9, 10, 22, 0, 0, 'Asia/Beirut'));

    [$therapist, $profile] = reminderTherapist();
    $profile->forceFill([
        'reminder_mode' => ReminderMode::FixedTime,
        'reminder_time' => '22:00:00',
    ])->save();
    $patient = reminderPatient($therapist);

    $appointment = reminderAppointment($therapist, $patient, [
        'date' => '2026-09-11',
        'time' => '12:00:00',
        'reminder_job_id' => null,
        'reminder_sent_at' => null,
    ]);

    $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)
        ->assertSuccessful();

    $fresh = $appointment->fresh();
    expect($fresh->reminder_job_id)->not->toBeNull()
        ->and($fresh->reminder_sent_at)->toBeNull();

    Queue::assertPushed(SendAppointmentReminderJob::class, 1);
    Queue::assertPushed(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use ($fresh): bool {
        return $job->appointmentId === $fresh->id
            && $job->jobId === $fresh->reminder_job_id
            && $job->afterCommit === true;
    });
});

it('does not queue appointments for relative-mode therapists even at a matching clock time', function (): void {
    [$therapist, $profile] = reminderTherapist();
    $profile->forceFill([
        'reminder_mode' => ReminderMode::Relative,
        'reminder_time' => '10:00:00',
    ])->save();
    $patient = reminderPatient($therapist);

    reminderAppointment($therapist, $patient, [
        'date' => '2026-07-22',
        'time' => '15:00:00',
    ]);

    $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)
        ->assertSuccessful();

    Queue::assertNotPushed(SendAppointmentReminderJob::class);
    expect(AppointmentSchedule::query()->whereNotNull('reminder_job_id')->count())->toBe(0);
});

it('matches reminder_time by hour and minute ignoring stored seconds', function (): void {
    Carbon::setTestNow(Carbon::create(2026, 7, 22, 9, 0, 45, 'Asia/Beirut'));

    [$therapist, $profile] = reminderTherapist();
    $profile->forceFill([
        'reminder_mode' => ReminderMode::FixedTime,
        'reminder_time' => '09:00:00',
    ])->save();
    $patient = reminderPatient($therapist);

    $appointment = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-22',
        'time' => '14:00:00',
        'status' => AppointmentStatus::Scheduled->value,
    ]);

    $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)
        ->assertSuccessful();

    expect($appointment->fresh()->reminder_job_id)->not->toBeNull();
    Queue::assertPushed(SendAppointmentReminderJob::class, 1);
});
