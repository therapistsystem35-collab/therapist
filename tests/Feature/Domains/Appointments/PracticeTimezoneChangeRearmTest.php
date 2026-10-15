<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Actions\CloseAppointmentAtEndTimeAction;
use App\Domains\Appointments\Actions\RearmTherapistUpcomingRemindersAction;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Jobs\CloseAppointmentAtEndTimeJob;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentReminderRepository;
use App\Domains\Appointments\Services\AppointmentReminderService;
use App\Domains\Appointments\Support\AppointmentReminderClaimToken;
use App\Domains\Therapists\Actions\UpdateTherapistReminderTimingAction;
use App\Domains\Therapists\Actions\UpdateTherapistTimezoneAction;
use App\Domains\Therapists\DTO\UpdateTherapistReminderTimingData;
use App\Domains\Therapists\DTO\UpdateTherapistTimezoneData;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/*
| A practice zone change never rewrites appointment rows. Their reminder and
| auto-close instants are read in the practice zone, so they move with it and
| are re-armed. Sent reminders are never resent.
*/

beforeEach(function (): void {
    reminderUseZone('Asia/Beirut', 2026, 10, 20, 10);
    config([
        'app.timezone' => 'Asia/Beirut',
        'services.twilio.whatsapp_appointment_reminder_template' => 'HXfea8bae2f376b88e6c789c5d7b207e7a',
        'services.twilio.whatsapp_appointment_reminder_private_template' => 'HX9d4f143b8247ede750a24492396b45ab',
    ]);
    $this->channel = reminderBindRecordingChannel();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function zoneChangeTo(User $therapist, string $zone): void
{
    app(UpdateTherapistTimezoneAction::class)->execute(new UpdateTherapistTimezoneData(
        therapistUserId: (int) $therapist->id,
        timezone: $zone,
    ));
}

/**
 * @param  class-string  $jobClass
 */
function zoneChangePushedDelay(string $jobClass, int $appointmentId, string $jobId): ?string
{
    $delay = null;

    Queue::assertPushed($jobClass, function (object $job) use ($appointmentId, $jobId, &$delay): bool {
        if ($job->appointmentId !== $appointmentId || $job->jobId !== $jobId) {
            return false;
        }

        $delay = Carbon::instance($job->delay)->utc()->toDateTimeString();

        return true;
    });

    return $delay;
}

function zoneChangeSummary(): AuditLog
{
    return AuditLog::query()
        ->where('action', RearmTherapistUpcomingRemindersAction::ACTION_TIMEZONE_CHANGE_REARMED)
        ->sole();
}

describe('Beirut to Freetown', function (): void {
    beforeEach(function (): void {
        Queue::fake();
        [$this->therapist] = reminderTherapist();
        $this->patient = reminderPatient($this->therapist);
    });

    it('re-arms a future unsent reminder and its close job from the new zone under new job ids', function (): void {
        $oldReminder = (string) Str::uuid();
        $oldClose = (string) Str::uuid();
        $row = reminderAppointment($this->therapist, $this->patient, [
            'date' => '2026-10-22',
            'time' => '09:00:00',
            'duration' => 45,
            'reminder_job_id' => $oldReminder,
            'close_job_id' => $oldClose,
        ]);

        zoneChangeTo($this->therapist, 'Africa/Freetown');

        $fresh = $row->fresh();

        // 09:00 on 22 Oct: 06:00Z read in Beirut, 09:00Z read in Freetown.
        expect($fresh->reminder_job_id)->not->toBeNull()
            ->and($fresh->reminder_job_id)->not->toBe($oldReminder)
            ->and($fresh->close_job_id)->not->toBeNull()
            ->and($fresh->close_job_id)->not->toBe($oldClose)
            ->and(zoneChangePushedDelay(SendAppointmentReminderJob::class, $row->id, $fresh->reminder_job_id))->toBe('2026-10-21 09:00:00')
            ->and(zoneChangePushedDelay(CloseAppointmentAtEndTimeJob::class, $row->id, $fresh->close_job_id))->toBe('2026-10-22 09:45:00');

        expect(AuditLog::query()
            ->where('action', 'reminder.armed')
            ->where('entity_id', $row->id)
            ->where('new_values->trigger', 'timezone_change')
            ->exists())->toBeTrue();

        // The superseded jobs exit at their token checks.
        app(AppointmentReminderService::class)->send($row->id, $oldReminder, 1);
        app(CloseAppointmentAtEndTimeAction::class)->execute($row->id, $oldClose);

        expect($this->channel->messages)->toBe([])
            ->and($row->fresh()->status)->toBe(AppointmentStatus::Scheduled);
    });

    it('never rewrites date, time or the timezone label', function (): void {
        $row = reminderAppointment($this->therapist, $this->patient, [
            'date' => '2026-10-22',
            'time' => '09:00:00',
            'duration' => 45,
            'reminder_job_id' => (string) Str::uuid(),
        ]);
        $sentRow = reminderAppointment($this->therapist, $this->patient, [
            'date' => '2026-10-21',
            'time' => '14:30:00',
            'duration' => 45,
            'reminder_sent_at' => now()->subHour(),
        ]);

        zoneChangeTo($this->therapist, 'Africa/Freetown');

        foreach ([$row, $sentRow] as $before) {
            $after = $before->fresh();

            expect($after->date->format('Y-m-d'))->toBe($before->date->format('Y-m-d'))
                ->and(substr((string) $after->time, 0, 8))->toBe(substr((string) $before->time, 0, 8))
                ->and($after->timezone)->toBe('Asia/Beirut')
                ->and($after->duration)->toBe(45);
        }

        expect(AuditLog::query()->where('action', 'appointment.datetime.changed')->exists())->toBeFalse();
    });

    it('does not resend a sent reminder and audits the suppression', function (): void {
        $sentAt = now()->subHour()->startOfSecond();
        $sentRow = reminderAppointment($this->therapist, $this->patient, [
            'date' => '2026-10-21',
            'time' => '14:30:00',
            'duration' => 45,
            'reminder_sent_at' => $sentAt,
        ]);

        zoneChangeTo($this->therapist, 'Africa/Freetown');

        $fresh = $sentRow->fresh();

        expect($fresh->reminder_sent_at?->equalTo($sentAt))->toBeTrue()
            ->and($fresh->reminder_job_id)->toBeNull()
            ->and($this->channel->messages)->toBe([]);

        Queue::assertNotPushed(SendAppointmentReminderJob::class);

        $suppressed = AuditLog::query()
            ->where('action', RearmTherapistUpcomingRemindersAction::ACTION_RESEND_SUPPRESSED_TIMEZONE_CHANGE)
            ->sole();

        expect((int) $suppressed->entity_id)->toBe($sentRow->id)
            ->and($suppressed->old_values)->toMatchArray(['timezone' => 'Asia/Beirut'])
            ->and($suppressed->new_values)->toMatchArray([
                'appointment_id' => $sentRow->id,
                'timezone' => 'Africa/Freetown',
            ]);

        // Its close instant still moves.
        expect(zoneChangePushedDelay(CloseAppointmentAtEndTimeJob::class, $sentRow->id, (string) $fresh->close_job_id))
            ->toBe('2026-10-21 15:15:00');
    });

    it('skips a row an in-flight send has claimed, so that send can still complete', function (): void {
        $claim = AppointmentReminderClaimToken::mint();
        $claimed = reminderAppointment($this->therapist, $this->patient, [
            'date' => '2026-10-23',
            'time' => '11:00:00',
            'duration' => 45,
            'reminder_job_id' => $claim,
        ]);

        zoneChangeTo($this->therapist, 'Africa/Freetown');

        expect($claimed->fresh()->reminder_job_id)->toBe($claim);
        Queue::assertNotPushed(SendAppointmentReminderJob::class);

        expect(app(AppointmentReminderRepository::class)->markSentIfCurrent($claimed->id, $claim, now()))->toBeTrue();
    });

    it('stops a retried stale send from marking the re-armed reminder as sent', function (): void {
        $oldReminder = (string) Str::uuid();
        $row = reminderAppointment($this->therapist, $this->patient, [
            'date' => '2026-10-22',
            'time' => '09:00:00',
            'duration' => 45,
            'reminder_job_id' => $oldReminder,
        ]);

        zoneChangeTo($this->therapist, 'Africa/Freetown');
        $rearmedJobId = (string) $row->fresh()->reminder_job_id;

        // The old job retries after an earlier failed attempt.
        app(AppointmentReminderService::class)->send($row->id, $oldReminder, 2);

        expect($row->fresh()->reminder_sent_at)->toBeNull()
            ->and($row->fresh()->reminder_job_id)->toBe($rearmedJobId)
            ->and($this->channel->messages)->toBe([]);
    });

    it('leaves past, cancelled and other therapists\' rows alone and re-arms close jobs for guests', function (): void {
        $pastReminder = (string) Str::uuid();
        $pastClose = (string) Str::uuid();
        $past = reminderAppointment($this->therapist, $this->patient, [
            'date' => '2026-10-19',
            'time' => '09:00:00',
            'duration' => 45,
            'reminder_job_id' => $pastReminder,
            'close_job_id' => $pastClose,
        ]);
        $cancelled = reminderAppointment($this->therapist, $this->patient, [
            'date' => '2026-10-24',
            'time' => '09:00:00',
            'duration' => 45,
            'status' => AppointmentStatus::Cancelled->value,
        ]);
        $guest = AppointmentSchedule::factory()->guest()->scheduled()->create([
            'therapist_id' => $this->therapist->id,
            'date' => '2026-10-22',
            'time' => '10:00:00',
            'duration' => 45,
        ]);
        [$otherTherapist] = reminderTherapist('Nour', 'Aziz');
        $otherToken = (string) Str::uuid();
        $other = reminderAppointment($otherTherapist, reminderPatient($otherTherapist, '+96170222222'), [
            'date' => '2026-10-22',
            'time' => '09:00:00',
            'duration' => 45,
            'reminder_job_id' => $otherToken,
        ]);

        zoneChangeTo($this->therapist, 'Africa/Freetown');

        expect($past->fresh()->reminder_job_id)->toBe($pastReminder)
            ->and($past->fresh()->close_job_id)->toBe($pastClose)
            ->and($cancelled->fresh()->close_job_id)->toBeNull()
            ->and($cancelled->fresh()->reminder_job_id)->toBeNull()
            ->and($other->fresh()->reminder_job_id)->toBe($otherToken)
            ->and($guest->fresh()->reminder_job_id)->toBeNull()
            ->and(zoneChangePushedDelay(CloseAppointmentAtEndTimeJob::class, $guest->id, (string) $guest->fresh()->close_job_id))
            ->toBe('2026-10-22 10:45:00');

        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });

    it('writes one summary with both zones, counts and skip reasons', function (): void {
        reminderAppointment($this->therapist, $this->patient, [
            'date' => '2026-10-22', 'time' => '09:00:00', 'duration' => 45, 'reminder_job_id' => (string) Str::uuid(),
        ]);
        reminderAppointment($this->therapist, $this->patient, [
            'date' => '2026-10-21', 'time' => '14:30:00', 'duration' => 45, 'reminder_sent_at' => now()->subHour(),
        ]);
        reminderAppointment($this->therapist, $this->patient, [
            'date' => '2026-10-23', 'time' => '11:00:00', 'duration' => 45, 'reminder_job_id' => AppointmentReminderClaimToken::mint(),
        ]);
        AppointmentSchedule::factory()->guest()->scheduled()->create([
            'therapist_id' => $this->therapist->id, 'date' => '2026-10-22', 'time' => '10:00:00', 'duration' => 45,
        ]);

        zoneChangeTo($this->therapist, 'Africa/Freetown');

        $summary = zoneChangeSummary();

        expect((int) $summary->user_id)->toBe($this->therapist->id)
            ->and($summary->old_values)->toEqual(['timezone' => 'Asia/Beirut'])
            ->and($summary->new_values)->toEqual([
                'timezone' => 'Africa/Freetown',
                'reminders_rearmed' => 1,
                'close_jobs_rearmed' => 4,
                'skipped_opted_out' => 0,
                'completed_on_change_ids' => [],
                'skipped' => [
                    'reminder_already_sent' => 1,
                    'in_flight_claim' => 1,
                    'not_due_now' => 0,
                ],
            ]);
    });

    it('counts opted-out reminders without invoking the arm safety gate', function (): void {
        $this->patient->forceFill(['appointment_reminders_enabled' => false])->save();

        foreach (range(1, 3) as $day) {
            reminderAppointment($this->therapist, $this->patient, [
                'date' => '2026-10-'.(21 + $day),
                'time' => '09:00:00',
                'duration' => 45,
                'reminder_job_id' => (string) Str::uuid(),
            ]);
        }

        zoneChangeTo($this->therapist, 'Africa/Freetown');

        expect(AuditLog::query()->where('action', 'reminder.skipped_patient_opted_out')->count())->toBe(0)
            ->and(zoneChangeSummary()->new_values['skipped_opted_out'])->toBe(3)
            ->and(zoneChangeSummary()->new_values['reminders_rearmed'])->toBe(0);
    });

    it('moves each side of the 25 Oct 2026 Beirut DST change by its own offset', function (): void {
        $beforeChange = reminderAppointment($this->therapist, $this->patient, [
            'date' => '2026-10-24', 'time' => '12:00:00', 'duration' => 45, 'reminder_job_id' => (string) Str::uuid(),
        ]);
        $afterChange = reminderAppointment($this->therapist, $this->patient, [
            'date' => '2026-10-26', 'time' => '12:00:00', 'duration' => 45, 'reminder_job_id' => (string) Str::uuid(),
        ]);

        zoneChangeTo($this->therapist, 'Africa/Freetown');

        $before = $beforeChange->fresh();
        $after = $afterChange->fresh();
        $beforeRemind = zoneChangePushedDelay(SendAppointmentReminderJob::class, $before->id, $before->reminder_job_id);
        $afterRemind = zoneChangePushedDelay(SendAppointmentReminderJob::class, $after->id, $after->reminder_job_id);

        // Read in Beirut these were 09:00Z (EEST, +3) and 10:00Z (EET, +2).
        expect($beforeRemind)->toBe('2026-10-23 12:00:00')
            ->and($afterRemind)->toBe('2026-10-25 12:00:00')
            ->and((int) Carbon::parse('2026-10-23 09:00:00', 'UTC')->diffInHours(Carbon::parse($beforeRemind, 'UTC')))->toBe(3)
            ->and((int) Carbon::parse('2026-10-25 10:00:00', 'UTC')->diffInHours(Carbon::parse($afterRemind, 'UTC')))->toBe(2)
            ->and(zoneChangePushedDelay(CloseAppointmentAtEndTimeJob::class, $before->id, $before->close_job_id))->toBe('2026-10-24 12:45:00')
            ->and(zoneChangePushedDelay(CloseAppointmentAtEndTimeJob::class, $after->id, $after->close_job_id))->toBe('2026-10-26 12:45:00');
    });
});

describe('Freetown to Beirut (instants move earlier)', function (): void {
    it('drops the reminder, closes a row that has already ended in the new zone, and records its id', function (): void {
        Queue::fake();
        reminderUseZone('Africa/Freetown', 2026, 10, 20, 10);
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $oldReminder = (string) Str::uuid();

        // 11:00 today: 11:00Z read in Freetown (future), 08:00Z read in Beirut (over).
        $row = reminderAppointment($therapist, $patient, [
            'date' => '2026-10-20',
            'time' => '11:00:00',
            'duration' => 45,
            'timezone' => 'Africa/Freetown',
            'reminder_job_id' => $oldReminder,
        ]);
        // 15:00 today is 12:00Z read in Beirut: still ahead, so not closed.
        reminderAppointment($therapist, $patient, [
            'date' => '2026-10-20',
            'time' => '15:00:00',
            'duration' => 45,
            'timezone' => 'Africa/Freetown',
        ]);

        $rearm = app(RearmTherapistUpcomingRemindersAction::class);

        // What the Settings confirm dialog shows before saving.
        expect($rearm->countCompletedByTimezoneChange($therapist->id, 'Asia/Beirut'))->toBe(1)
            ->and($rearm->countCompletedByTimezoneChange($therapist->id, 'Africa/Freetown'))->toBe(0)
            ->and($rearm->countCompletedByTimezoneChange($therapist->id, 'Bogus/Zone'))->toBe(0)
            ->and($rearm->countCompletedByTimezoneChange($therapist->id, 'America/Toronto'))->toBe(0);

        zoneChangeTo($therapist, 'Asia/Beirut');

        $fresh = $row->fresh();

        // Now is 10:00Z: no reminder is due any more, and the close job runs at once.
        expect($fresh->reminder_job_id)->toBeNull()
            ->and($fresh->status)->toBe(AppointmentStatus::Scheduled)
            ->and(zoneChangePushedDelay(CloseAppointmentAtEndTimeJob::class, $row->id, (string) $fresh->close_job_id))
            ->toBe('2026-10-20 10:00:00')
            ->and(zoneChangeSummary()->new_values['skipped']['not_due_now'])->toBe(1)
            ->and(zoneChangeSummary()->new_values['completed_on_change_ids'])->toBe([$row->id]);

        Queue::assertNotPushed(SendAppointmentReminderJob::class, fn (SendAppointmentReminderJob $job): bool => $job->appointmentId === $row->id);
    });
});

describe('transaction boundary', function (): void {
    beforeEach(function (): void {
        // A real driver honours after_commit (as redis does in production); the fake does not.
        config(['queue.default' => 'database']);
        $this->baseLevel = DB::transactionLevel();
        $this->queuedAtLevels = [];
        Event::listen(JobQueued::class, function (): void {
            $this->queuedAtLevels[] = DB::transactionLevel();
        });
        [$this->therapist] = reminderTherapist();
        $this->oldReminder = (string) Str::uuid();
        $this->oldClose = (string) Str::uuid();
        $this->row = reminderAppointment($this->therapist, reminderPatient($this->therapist), [
            'date' => '2026-10-22',
            'time' => '09:00:00',
            'duration' => 45,
            'reminder_job_id' => $this->oldReminder,
            'close_job_id' => $this->oldClose,
        ]);
    });

    it('pushes the re-armed jobs only after the re-arm transaction commits', function (): void {
        zoneChangeTo($this->therapist, 'Africa/Freetown');

        expect(DB::table('jobs')->count())->toBe(2)
            ->and($this->queuedAtLevels)->toBe([$this->baseLevel, $this->baseLevel]);
    });

    it('leaves no job behind and restores both tokens when the re-arm rolls back', function (): void {
        // Fail the last write inside the re-arm transaction.
        $failSummary = true;
        AuditLog::creating(static function (AuditLog $log) use (&$failSummary): void {
            if ($failSummary && $log->action === RearmTherapistUpcomingRemindersAction::ACTION_TIMEZONE_CHANGE_REARMED) {
                throw new RuntimeException('audit store unavailable');
            }
        });

        expect(fn () => zoneChangeTo($this->therapist, 'Africa/Freetown'))
            ->toThrow(RuntimeException::class, 'audit store unavailable');

        $fresh = $this->row->fresh();

        expect(DB::table('jobs')->count())->toBe(0)
            ->and($this->queuedAtLevels)->toBe([])
            ->and($fresh->reminder_job_id)->toBe($this->oldReminder)
            ->and($fresh->close_job_id)->toBe($this->oldClose)
            ->and(AuditLog::query()->where('action', 'reminder.armed')->exists())->toBeFalse()
            // The zone write is not rolled back with the failed re-arm.
            ->and($this->therapist->therapistProfile()->value('timezone'))->toBe('Africa/Freetown');

        // Re-saving the same zone retries the re-arm.
        $failSummary = false;
        zoneChangeTo($this->therapist, 'Africa/Freetown');

        $retried = $this->row->fresh();

        expect($retried->reminder_job_id)->not->toBe($this->oldReminder)
            ->and($retried->close_job_id)->not->toBe($this->oldClose)
            ->and(DB::table('jobs')->count())->toBe(2)
            ->and(zoneChangeSummary()->old_values)->toEqual(['timezone' => 'Africa/Freetown']);
    });
});

it('lets a reminder timing re-arm skip an in-flight claim too', function (): void {
    Queue::fake();
    [$therapist] = reminderTherapist();
    $claim = AppointmentReminderClaimToken::mint();
    $claimed = reminderAppointment($therapist, reminderPatient($therapist), [
        'date' => '2026-10-23',
        'time' => '11:00:00',
        'duration' => 45,
        'reminder_job_id' => $claim,
    ]);

    app(UpdateTherapistReminderTimingAction::class)->execute(new UpdateTherapistReminderTimingData(
        therapistUserId: (int) $therapist->id,
        reminderMode: ReminderMode::FixedTime,
        reminderTime: '09:00',
    ));

    expect($claimed->fresh()->reminder_job_id)->toBe($claim);
});
