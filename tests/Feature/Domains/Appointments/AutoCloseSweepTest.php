<?php

declare(strict_types=1);

use App\Domains\Appointments\Actions\CloseAppointmentAtEndTimeAction;
use App\Domains\Appointments\Actions\SweepOverdueAppointmentsAction;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentStatusSource;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Models\AppointmentStatusEvent;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;

/*
 * Backstop sweep for the auto close job (theralink:sweep-overdue-appointments). The default
 * cutoff is 2026-11-05 00:00 Asia/Beirut; "now" is 2026-11-10 12:00 Beirut in every test.
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-10 12:00:00', 'Asia/Beirut'));

    $user = User::factory()->therapist()->create();
    $this->therapist = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id, 'timezone' => 'Asia/Beirut']);
    $this->patient = Patient::factory()->create([
        'user_id' => User::factory()->patient()->create()->id,
        'therapist_id' => $user->id,
    ]);
});

/**
 * A row written straight to the table, as a seeder or a lost job leaves it: Scheduled,
 * with an initial status event and (optionally) a close token nobody will redeem.
 *
 * @param  array<string, mixed>  $overrides
 */
function sweepAppt(array $overrides = []): AppointmentSchedule
{
    // close_job_id is not fillable.
    $closeJobId = $overrides['close_job_id'] ?? null;
    unset($overrides['close_job_id']);

    $appointment = AppointmentSchedule::create(array_merge([
        'therapist_id' => test()->therapist->user_id,
        'patient_id' => test()->patient->id,
        'date' => '2026-11-08',
        'time' => '10:00:00',
        'duration' => 45,
        'type' => 'followup',
        'status' => AppointmentStatus::Scheduled->value,
    ], $overrides));
    $appointment->forceFill(['close_job_id' => $closeJobId])->save();

    return $appointment->fresh();
}

function sweepEvents(AppointmentSchedule $appointment): int
{
    return AppointmentStatusEvent::query()->where('appointment_schedule_id', $appointment->id)->count();
}

it('completes a scheduled row that ended after the cutoff, once, as the system', function (): void {
    $row = sweepAppt(['close_job_id' => 'lost-job']);

    expect(app(SweepOverdueAppointmentsAction::class)->execute())->toBe(1);

    $row->refresh();
    $event = AppointmentStatusEvent::query()->where('appointment_schedule_id', $row->id)->sole();
    expect($row->status)->toBe(AppointmentStatus::Completed)
        ->and($row->close_job_id)->toBeNull()
        ->and($event->to_status)->toBe(AppointmentStatus::Completed->value)
        ->and($event->source)->toBe(AppointmentStatusSource::System);
});

it('never touches a row that ended before the cutoff', function (): void {
    // Ends 2026-11-04 23:45 Beirut, fifteen minutes before the cutoff.
    $before = sweepAppt(['date' => '2026-11-04', 'time' => '23:00:00']);
    $stuck = sweepAppt(['date' => '2026-10-12', 'time' => '22:01:00', 'close_job_id' => 'lost-job']);

    expect(app(SweepOverdueAppointmentsAction::class)->execute())->toBe(0)
        ->and($before->refresh()->status)->toBe(AppointmentStatus::Scheduled)
        ->and($stuck->refresh()->status)->toBe(AppointmentStatus::Scheduled)
        ->and($stuck->close_job_id)->toBe('lost-job')
        ->and(sweepEvents($stuck))->toBe(0);
});

it('closes a row that ends exactly at the cutoff', function (): void {
    $row = sweepAppt(['date' => '2026-11-04', 'time' => '23:15:00']);

    expect(app(SweepOverdueAppointmentsAction::class)->execute())->toBe(1)
        ->and($row->refresh()->status)->toBe(AppointmentStatus::Completed);
});

it('leaves a row still running or in the future, and rows not Scheduled', function (): void {
    $running = sweepAppt(['date' => '2026-11-10', 'time' => '11:30:00']);
    $future = sweepAppt(['date' => '2026-11-12']);
    $cancelled = sweepAppt(['status' => AppointmentStatus::Cancelled->value]);
    $missed = sweepAppt(['status' => AppointmentStatus::Missed->value]);

    expect(app(SweepOverdueAppointmentsAction::class)->execute())->toBe(0)
        ->and($running->refresh()->status)->toBe(AppointmentStatus::Scheduled)
        ->and($future->refresh()->status)->toBe(AppointmentStatus::Scheduled)
        ->and($cancelled->refresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and($missed->refresh()->status)->toBe(AppointmentStatus::Missed);
});

it('reads the end in the practice zone', function (): void {
    $this->therapist->update(['timezone' => 'America/New_York']);
    // 2026-11-10 05:30 in New York is 12:30 Beirut: not over yet at 12:00 Beirut.
    $row = sweepAppt(['date' => '2026-11-10', 'time' => '04:50:00']);

    expect(app(SweepOverdueAppointmentsAction::class)->execute())->toBe(0)
        ->and($row->refresh()->status)->toBe(AppointmentStatus::Scheduled);
});

it('does not complete or log twice when the job runs after the sweep', function (): void {
    $row = sweepAppt(['close_job_id' => 'job-1']);

    app(SweepOverdueAppointmentsAction::class)->execute();
    app(CloseAppointmentAtEndTimeAction::class)->execute((int) $row->id, 'job-1');

    expect($row->refresh()->status)->toBe(AppointmentStatus::Completed)
        ->and(sweepEvents($row))->toBe(1);
});

it('does not complete or log twice when the sweep runs after the job', function (): void {
    $row = sweepAppt(['close_job_id' => 'job-1']);

    app(CloseAppointmentAtEndTimeAction::class)->execute((int) $row->id, 'job-1');

    expect(app(SweepOverdueAppointmentsAction::class)->execute())->toBe(0)
        ->and($row->refresh()->status)->toBe(AppointmentStatus::Completed)
        ->and(sweepEvents($row))->toBe(1);
});

it('rechecks the end under the lock, so a row moved into the future is skipped', function (): void {
    $row = sweepAppt();
    // Rescheduled between the sweep's read and its lock.
    $row->update(['date' => '2026-11-20']);

    $closed = app(CloseAppointmentAtEndTimeAction::class)->closeOverdue(
        (int) $row->id,
        SweepOverdueAppointmentsAction::cutoff(),
        CarbonImmutable::now(),
    );

    expect($closed)->toBeFalse()
        ->and($row->refresh()->status)->toBe(AppointmentStatus::Scheduled);
});

it('reports the rows that ended before the cutoff and writes nothing', function (): void {
    $stuckA = sweepAppt(['date' => '2026-10-12', 'time' => '22:01:00']);
    $stuckB = sweepAppt(['date' => '2026-08-04']);
    $due = sweepAppt();
    sweepAppt(['date' => '2026-10-12', 'status' => AppointmentStatus::Completed->value]);

    $this->artisan('theralink:sweep-overdue-appointments', ['--report' => true])
        ->expectsOutputToContain('left untouched: 2.')
        ->assertSuccessful();

    expect($stuckA->refresh()->status)->toBe(AppointmentStatus::Scheduled)
        ->and($stuckB->refresh()->status)->toBe(AppointmentStatus::Scheduled)
        ->and($due->refresh()->status)->toBe(AppointmentStatus::Scheduled)
        ->and(AppointmentStatusEvent::query()->count())->toBe(0);
});

it('does not count a row still running before the cutoff has passed', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'Asia/Beirut'));
    sweepAppt(['date' => '2026-11-04', 'time' => '11:30:00']);
    sweepAppt(['date' => '2026-11-03']);

    expect(app(SweepOverdueAppointmentsAction::class)->countEndedBeforeCutoff())->toBe(1);
});

it('runs the sweep from the command', function (): void {
    sweepAppt();

    $this->artisan('theralink:sweep-overdue-appointments')
        ->expectsOutputToContain('Overdue appointments completed (cutoff 2026-11-05T00:00:00+02:00): 1.')
        ->assertSuccessful();
});

it('is scheduled every configured number of minutes', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'theralink:sweep-overdue-appointments'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('*/5 * * * *');
});
