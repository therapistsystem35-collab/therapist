<?php

declare(strict_types=1);

use App\Console\Commands\SendFixedTimeAppointmentRemindersCommand;
use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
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

it('queues todays linked unsent scheduled appointments for therapists whose reminder_time matches now', function (string $zone): void {
    reminderUseZone($zone);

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
})->with('engine zones');

it('ignores fixed-time therapists whose reminder_time does not match the current minute', function (string $zone): void {
    reminderUseZone($zone);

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
})->with('engine zones');

it('excludes walk-ins already-sent and appointments more than 24 hours out from the batch query', function (string $zone): void {
    reminderUseZone($zone);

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
})->with('engine zones');

it('queues a tomorrow-dated appointment whose start is within 24 hours at the evening fixed-time batch', function (string $zone): void {
    reminderUseZone($zone, 2026, 9, 10, 22);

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
})->with('engine zones');

it('does not queue appointments for relative-mode therapists even at a matching clock time', function (string $zone): void {
    reminderUseZone($zone);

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
})->with('engine zones');

it('matches reminder_time by hour and minute ignoring stored seconds', function (string $zone): void {
    reminderUseZone($zone, 2026, 7, 22, 9, 0, 45);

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
})->with('engine zones');

describe('per practice zone', function (): void {
    it('fires each practice at its own local reminder_time, not the Beirut clock', function (): void {
        [$beirutTherapist, $beirutProfile] = reminderTherapist();
        $beirutProfile->forceFill([
            'timezone' => 'Asia/Beirut',
            'reminder_mode' => ReminderMode::FixedTime,
            'reminder_time' => '08:00:00',
        ])->save();
        [$freetownTherapist, $freetownProfile] = reminderTherapist('Sia', 'Kamara');
        $freetownProfile->forceFill([
            'timezone' => 'Africa/Freetown',
            'reminder_mode' => ReminderMode::FixedTime,
            'reminder_time' => '08:00:00',
        ])->save();

        $beirutRow = reminderAppointment($beirutTherapist, reminderPatient($beirutTherapist), [
            'date' => '2026-07-22',
            'time' => '15:00:00',
            'timezone' => 'Asia/Beirut',
        ]);
        $freetownRow = reminderAppointment($freetownTherapist, reminderPatient($freetownTherapist, '+23276111111'), [
            'date' => '2026-07-22',
            'time' => '15:00:00',
            'timezone' => 'Africa/Freetown',
        ]);

        // 05:00 UTC = 08:00 in Beirut (EEST), 05:00 in Freetown.
        Carbon::setTestNow(Carbon::create(2026, 7, 22, 5, 0, 0, 'UTC'));
        $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)->assertSuccessful();

        expect($beirutRow->fresh()->reminder_job_id)->not->toBeNull()
            ->and($freetownRow->fresh()->reminder_job_id)->toBeNull();

        // 08:00 UTC = 08:00 in Freetown.
        Carbon::setTestNow(Carbon::create(2026, 7, 22, 8, 0, 0, 'UTC'));
        $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)->assertSuccessful();

        expect($freetownRow->fresh()->reminder_job_id)->not->toBeNull();
        Queue::assertPushed(SendAppointmentReminderJob::class, 2);
    });

    it('fires a GMT practice set to 12am at its own midnight, not at 9pm on the Beirut midnight', function (): void {
        [$therapist, $profile] = reminderTherapist();
        $profile->forceFill([
            'timezone' => 'Africa/Freetown',
            'reminder_mode' => ReminderMode::FixedTime,
            'reminder_time' => '00:00:00',
        ])->save();
        $row = reminderAppointment($therapist, reminderPatient($therapist), [
            'date' => '2026-07-23',
            'time' => '10:00:00',
            'timezone' => 'Asia/Beirut',
        ]);

        // 21:00Z = 00:00 in Beirut (EEST), 21:00 in Freetown.
        Carbon::setTestNow(Carbon::create(2026, 7, 22, 21, 0, 0, 'UTC'));
        $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)->assertSuccessful();

        expect($row->fresh()->reminder_job_id)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);

        // 00:00Z = 00:00 in Freetown.
        Carbon::setTestNow(Carbon::create(2026, 7, 23, 0, 0, 0, 'UTC'));
        $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)->assertSuccessful();

        expect($row->fresh()->reminder_job_id)->not->toBeNull();
        Queue::assertPushed(SendAppointmentReminderJob::class, 1);
    });

    it('fires 08:00 on each side of the 25 Oct 2026 Beirut DST change at the local minute', function (string $date, int $beirutFiresAtUtc, int $beirutSilentAtUtc): void {
        [$beirutTherapist, $beirutProfile] = reminderTherapist();
        $beirutProfile->forceFill([
            'timezone' => 'Asia/Beirut',
            'reminder_mode' => ReminderMode::FixedTime,
            'reminder_time' => '08:00:00',
        ])->save();
        [$freetownTherapist, $freetownProfile] = reminderTherapist('Sia', 'Kamara');
        $freetownProfile->forceFill([
            'timezone' => 'Africa/Freetown',
            'reminder_mode' => ReminderMode::FixedTime,
            'reminder_time' => '08:00:00',
        ])->save();
        $beirutRow = reminderAppointment($beirutTherapist, reminderPatient($beirutTherapist), [
            'date' => $date,
            'time' => '15:00:00',
        ]);
        $freetownRow = reminderAppointment($freetownTherapist, reminderPatient($freetownTherapist, '+23276111111'), [
            'date' => $date,
            'time' => '15:00:00',
        ]);
        $runAt = function (int $hourUtc) use ($date): void {
            Carbon::setTestNow(Carbon::parse($date.' '.sprintf('%02d', $hourUtc).':00:00', 'UTC'));
            $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)->assertSuccessful();
        };

        // The other side's Beirut 08:00 is not 08:00 on this date.
        $runAt($beirutSilentAtUtc);
        expect($beirutRow->fresh()->reminder_job_id)->toBeNull()
            ->and($freetownRow->fresh()->reminder_job_id)->toBeNull();

        $runAt($beirutFiresAtUtc);
        expect($beirutRow->fresh()->reminder_job_id)->not->toBeNull()
            ->and($freetownRow->fresh()->reminder_job_id)->toBeNull();

        // 08:00 GMT all year.
        $runAt(8);
        expect($freetownRow->fresh()->reminder_job_id)->not->toBeNull();
        Queue::assertPushed(SendAppointmentReminderJob::class, 2);
    })->with([
        'before the change (EEST, +3)' => ['2026-10-24', 5, 6],
        'after the change (EET, +2)' => ['2026-10-26', 6, 5],
    ]);

    it('runs a batch set inside the repeated hour on both occurrences without queueing a row twice', function (): void {
        // Carbon's frozen clock resolves a Beirut-zoned now() in the repeated
        // hour to its second occurrence. A UTC storage zone keeps the frozen
        // instant exact; the batch still reads it on the practice (Beirut) clock.
        config(['app.timezone' => 'UTC']);
        [$therapist, $profile] = reminderTherapist();
        $profile->forceFill([
            'timezone' => 'Asia/Beirut',
            'reminder_mode' => ReminderMode::FixedTime,
            'reminder_time' => '23:30:00',
        ])->save();
        $patient = reminderPatient($therapist);
        // 12:00 EET on 25 Oct = 10:00Z: inside both windows.
        $inBoth = reminderAppointment($therapist, $patient, ['date' => '2026-10-25', 'time' => '12:00:00']);
        // 23:15 EET on 25 Oct = 21:15Z: past the first window's end (20:30Z), inside the second (21:30Z).
        $secondOnly = reminderAppointment($therapist, $patient, ['date' => '2026-10-25', 'time' => '23:15:00']);

        // First 23:30 on 24 Oct (EEST) = 20:30Z.
        Carbon::setTestNow(Carbon::create(2026, 10, 24, 20, 30, 0, 'UTC'));
        $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)->assertSuccessful();
        $firstJobId = $inBoth->fresh()->reminder_job_id;

        expect($firstJobId)->not->toBeNull()
            ->and($secondOnly->fresh()->reminder_job_id)->toBeNull();

        // Second 23:30 on 24 Oct (EET) = 21:30Z.
        Carbon::setTestNow(Carbon::create(2026, 10, 24, 21, 30, 0, 'UTC'));
        $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)->assertSuccessful();

        expect($inBoth->fresh()->reminder_job_id)->toBe($firstJobId)
            ->and($secondOnly->fresh()->reminder_job_id)->not->toBeNull();
        Queue::assertPushed(SendAppointmentReminderJob::class, fn (SendAppointmentReminderJob $job): bool => $job->appointmentId === $inBoth->id);
        Queue::assertPushed(SendAppointmentReminderJob::class, 2);
    });

    it('selects the 24 hour window by instant, reading every row in the practice zone', function (): void {
        [$therapist, $profile] = reminderTherapist();
        $profile->forceFill([
            'timezone' => 'Africa/Freetown',
            'reminder_mode' => ReminderMode::FixedTime,
            'reminder_time' => '08:00:00',
        ])->save();
        $patient = reminderPatient($therapist);

        $make = fn (string $date, string $time, string $zone): AppointmentSchedule => reminderAppointment($therapist, $patient, [
            'date' => $date,
            'time' => $time,
            'timezone' => $zone,
        ]);

        // Window is (08:00Z today, 08:00Z tomorrow]; every row reads as Freetown (UTC).
        $inside = $make('2026-07-23', '07:30:00', 'Africa/Freetown');
        $beyond = $make('2026-07-23', '08:30:00', 'Africa/Freetown');
        $alreadyStarted = $make('2026-07-22', '07:30:00', 'Africa/Freetown');
        // Labelled Beirut: 09:00 today is 06:00Z read as Beirut, but 09:00Z in the practice zone.
        $labelledBeirutInside = $make('2026-07-22', '09:00:00', 'Asia/Beirut');
        // Labelled Beirut: 09:30 tomorrow is 06:30Z read as Beirut, but 09:30Z in the practice zone.
        $labelledBeirutBeyond = $make('2026-07-23', '09:30:00', 'Asia/Beirut');

        Carbon::setTestNow(Carbon::create(2026, 7, 22, 8, 0, 0, 'UTC'));
        $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)->assertSuccessful();

        expect($inside->fresh()->reminder_job_id)->not->toBeNull()
            ->and($labelledBeirutInside->fresh()->reminder_job_id)->not->toBeNull()
            ->and($beyond->fresh()->reminder_job_id)->toBeNull()
            ->and($labelledBeirutBeyond->fresh()->reminder_job_id)->toBeNull()
            ->and($alreadyStarted->fresh()->reminder_job_id)->toBeNull()
            ->and($labelledBeirutInside->fresh()->timezone)->toBe('Asia/Beirut');

        Queue::assertPushed(SendAppointmentReminderJob::class, 2);
    });

    it('matches a profile holding an unusable zone on the default zone clock', function (): void {
        [$therapist, $profile] = reminderTherapist();
        $profile->forceFill([
            'timezone' => 'Bogus/Zone',
            'reminder_mode' => ReminderMode::FixedTime,
            'reminder_time' => '10:00:00',
        ])->save();

        $appointment = reminderAppointment($therapist, reminderPatient($therapist), [
            'date' => '2026-07-22',
            'time' => '15:00:00',
            'timezone' => 'Asia/Beirut',
        ]);

        Carbon::setTestNow(Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut'));
        $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)->assertSuccessful();

        expect($appointment->fresh()->reminder_job_id)->not->toBeNull();
    });
});
