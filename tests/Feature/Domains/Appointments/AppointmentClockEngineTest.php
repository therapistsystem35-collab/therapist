<?php

declare(strict_types=1);

use App\Domains\Appointments\Actions\ExportAppointmentsDayPdfAction;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Exceptions\InvalidAppointmentTimezoneException;
use App\Domains\Appointments\Jobs\CloseAppointmentAtEndTimeJob;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentReminderService;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Filament\Physio\Pages\Appointments;
use App\Filament\Physio\Support\AppointmentDetailPayload;
use Carbon\Carbon;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

/*
| F1: every engine reads date + time in the practice zone. These scenarios
| were wrong for any non-Beirut practice before AppointmentClock. The row's
| timezone column is a display label and never moves an instant.
*/

beforeEach(function (): void {
    reminderBootstrapTestClock();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function engineCloseDelay(AppointmentSchedule $appointment): Carbon
{
    $delay = null;

    Queue::assertPushed(CloseAppointmentAtEndTimeJob::class, function (CloseAppointmentAtEndTimeJob $job) use ($appointment, &$delay): bool {
        if ($job->appointmentId !== $appointment->id || $job->jobId !== $appointment->fresh()->close_job_id) {
            return false;
        }

        $delay = $job->delay;

        return true;
    });

    return Carbon::instance($delay);
}

function engineReminderDelay(AppointmentSchedule $appointment): Carbon
{
    $delay = null;

    Queue::assertPushed(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use ($appointment, &$delay): bool {
        if ($job->appointmentId !== $appointment->id) {
            return false;
        }

        $delay = $job->delay;

        return true;
    });

    return Carbon::instance($delay);
}

describe('a Freetown practice', function (): void {
    it('keeps a same-morning booking scheduled instead of completing it on create', function (): void {
        // 06:00 in Freetown is already 09:00 in Beirut.
        reminderUseZone('Africa/Freetown', 2026, 7, 22, 6);
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist, '+23276111111');

        $appointment = app(AppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-22', '08:00:00'),
        );

        expect($appointment->timezone)->toBe('Africa/Freetown')
            ->and($appointment->status)->toBe(AppointmentStatus::Scheduled)
            ->and(engineCloseDelay($appointment)->utc()->toDateTimeString())->toBe('2026-07-22 08:45:00')
            ->and(engineReminderDelay($appointment)->utc()->toDateTimeString())->toBe('2026-07-22 06:10:00');
    });

    it('arms the relative reminder 24 hours before the Freetown instant', function (): void {
        reminderUseZone('Africa/Freetown');
        [$therapist] = reminderTherapist();

        $appointment = app(AppointmentService::class)->create(
            reminderCreateData($therapist, reminderPatient($therapist), '2026-07-25', '09:00:00'),
        );

        expect(engineReminderDelay($appointment)->utc()->toDateTimeString())->toBe('2026-07-24 09:00:00')
            ->and(engineCloseDelay($appointment)->utc()->toDateTimeString())->toBe('2026-07-25 09:45:00');
    });

    it('arms the relative reminder from the practice zone for a row labelled Beirut', function (): void {
        reminderUseZone('Africa/Freetown');
        [$therapist] = reminderTherapist();
        $appointment = reminderAppointment($therapist, reminderPatient($therapist), [
            'date' => '2026-07-25',
            'time' => '09:00:00',
            'duration' => 45,
            'timezone' => 'Asia/Beirut',
        ]);

        app(AppointmentReminderService::class)->arm($appointment, 'create');

        // Read in Beirut this would be 06:00Z and remind at 06:00Z on the 24th.
        expect(engineReminderDelay($appointment)->utc()->toDateTimeString())->toBe('2026-07-24 09:00:00');
    });

    it('does not auto-close early: the close job waits for the practice-zone end', function (): void {
        // 07:00 in Freetown; a 09:00 row labelled Beirut would have ended at 06:45Z read in Beirut.
        reminderUseZone('Africa/Freetown', 2026, 7, 22, 7);
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $labelledBeirut = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-22',
            'time' => '09:00:00',
            'duration' => 45,
            'timezone' => 'Asia/Beirut',
        ]);

        $appointment = app(AppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-22', '09:00:00'),
        );

        expect($appointment->status)->toBe(AppointmentStatus::Scheduled)
            ->and(engineCloseDelay($appointment)->utc()->toDateTimeString())->toBe('2026-07-22 09:45:00')
            ->and($labelledBeirut->isPast())->toBeFalse()
            ->and(AppointmentDetailPayload::fromModel($labelledBeirut)['canRevertToScheduled'])->toBeTrue();
    });

    it('allows reverting a row whose Beirut reading has ended but whose real end has not', function (): void {
        reminderUseZone('Africa/Freetown', 2026, 7, 22, 6);
        [$therapist] = reminderTherapist();
        $appointment = reminderAppointment($therapist, reminderPatient($therapist), [
            'date' => '2026-07-22',
            'time' => '08:00:00',
            'status' => AppointmentStatus::Completed->value,
        ]);

        expect(AppointmentDetailPayload::fromModel($appointment)['canRevertToScheduled'])->toBeTrue()
            ->and($appointment->isPast())->toBeFalse();

        app(AppointmentService::class)->revertToScheduled($appointment->id, $therapist->id);

        expect($appointment->fresh()->status)->toBe(AppointmentStatus::Scheduled);
    });
});

describe('Beirut DST change on 25 Oct 2026', function (): void {
    it('arms reminders and close jobs on each side of the change at 3h then 2h from a GMT practice', function (): void {
        reminderUseZone('Asia/Beirut', 2026, 10, 20, 9);
        [$beirut] = reminderTherapist();
        [$freetown, $freetownProfile] = reminderTherapist('Sia', 'Kamara');
        $freetownProfile->forceFill(['timezone' => 'Africa/Freetown'])->save();
        $service = app(AppointmentService::class);
        $beirutPatient = reminderPatient($beirut);
        $freetownPatient = reminderPatient($freetown, '+23276111111');

        $rows = [];
        foreach (['2026-10-24', '2026-10-26'] as $date) {
            $rows[$date] = [
                'beirut' => $service->create(reminderCreateData($beirut, $beirutPatient, $date, '12:00:00')),
                'freetown' => $service->create(reminderCreateData($freetown, $freetownPatient, $date, '12:00:00')),
            ];
        }

        $utc = static fn (Carbon $at): string => $at->utc()->toDateTimeString();

        // Before the change: 12:00 EEST = 09:00Z, 3 hours ahead of 12:00 GMT.
        expect($utc(engineReminderDelay($rows['2026-10-24']['beirut'])))->toBe('2026-10-23 09:00:00')
            ->and($utc(engineReminderDelay($rows['2026-10-24']['freetown'])))->toBe('2026-10-23 12:00:00')
            ->and($utc(engineCloseDelay($rows['2026-10-24']['beirut'])))->toBe('2026-10-24 09:45:00')
            ->and($utc(engineCloseDelay($rows['2026-10-24']['freetown'])))->toBe('2026-10-24 12:45:00')
            // After the change: 12:00 EET = 10:00Z, 2 hours ahead.
            ->and($utc(engineReminderDelay($rows['2026-10-26']['beirut'])))->toBe('2026-10-25 10:00:00')
            ->and($utc(engineReminderDelay($rows['2026-10-26']['freetown'])))->toBe('2026-10-25 12:00:00')
            ->and($utc(engineCloseDelay($rows['2026-10-26']['beirut'])))->toBe('2026-10-26 10:45:00')
            ->and($utc(engineCloseDelay($rows['2026-10-26']['freetown'])))->toBe('2026-10-26 12:45:00');
    });

    it('closes a repeated-hour appointment from its first occurrence, and a GMT one at its only one', function (): void {
        reminderUseZone('Asia/Beirut', 2026, 10, 20, 9);
        [$beirut] = reminderTherapist();
        [$freetown, $freetownProfile] = reminderTherapist('Sia', 'Kamara');
        $freetownProfile->forceFill(['timezone' => 'Africa/Freetown'])->save();
        $service = app(AppointmentService::class);

        $repeated = $service->create(reminderCreateData($beirut, reminderPatient($beirut), '2026-10-24', '23:30:00'));
        $gmt = $service->create(reminderCreateData($freetown, reminderPatient($freetown, '+23276111111'), '2026-10-24', '23:30:00'));

        // First 23:30 on 24 Oct is +03:00 = 20:30Z; 45 elapsed minutes later is 21:15Z.
        expect(engineCloseDelay($repeated)->utc()->toDateTimeString())->toBe('2026-10-24 21:15:00')
            ->and(engineReminderDelay($repeated)->utc()->toDateTimeString())->toBe('2026-10-23 20:30:00')
            ->and(engineCloseDelay($gmt)->utc()->toDateTimeString())->toBe('2026-10-25 00:15:00')
            ->and(engineReminderDelay($gmt)->utc()->toDateTimeString())->toBe('2026-10-23 23:30:00');
    });

    it('closes each side of the change at its own offset', function (): void {
        reminderUseZone('Asia/Beirut', 2026, 10, 1, 9);
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $service = app(AppointmentService::class);

        $before = $service->create(reminderCreateData($therapist, $patient, '2026-10-24', '09:00:00'));
        $after = $service->create(reminderCreateData($therapist, $patient, '2026-10-26', '09:00:00'));

        expect(engineCloseDelay($before)->utc()->toDateTimeString())->toBe('2026-10-24 06:45:00')
            ->and(engineCloseDelay($after)->utc()->toDateTimeString())->toBe('2026-10-26 07:45:00');
    });

    it('arms start minus 24 elapsed hours across the change', function (): void {
        reminderUseZone('Asia/Beirut', 2026, 10, 1, 9);
        [$therapist] = reminderTherapist();

        // 12:00 EET on 25 Oct is 10:00Z; 24 hours earlier is 13:00 EEST on 24 Oct.
        $appointment = app(AppointmentService::class)->create(
            reminderCreateData($therapist, reminderPatient($therapist), '2026-10-25', '12:00:00'),
        );

        expect(engineReminderDelay($appointment)->utc()->toDateTimeString())->toBe('2026-10-24 10:00:00');
    });

    it('arms a repeated-hour appointment from its first occurrence', function (): void {
        reminderUseZone('Asia/Beirut', 2026, 10, 1, 9);
        [$therapist] = reminderTherapist();

        $appointment = app(AppointmentService::class)->create(
            reminderCreateData($therapist, reminderPatient($therapist), '2026-10-24', '23:30:00'),
        );

        // First 23:30 on 24 Oct is +03:00 = 20:30Z.
        expect(engineReminderDelay($appointment)->utc()->toDateTimeString())->toBe('2026-10-23 20:30:00');
    });

    it('closes a spring-gap appointment at the shifted instant', function (): void {
        reminderUseZone('Asia/Beirut', 2027, 3, 1, 9);
        [$therapist] = reminderTherapist();

        // 00:30 on 28 Mar 2027 does not exist in Beirut; it runs as 01:30 EEST.
        $appointment = app(AppointmentService::class)->create(
            reminderCreateData($therapist, reminderPatient($therapist), '2027-03-28', '00:30:00'),
        );

        expect(engineCloseDelay($appointment)->utc()->toDateTimeString())->toBe('2027-03-27 23:15:00');
    });
});

describe('an unusable stored zone', function (): void {
    it('degrades every display surface to the practice zone and reports once', function (): void {
        Exceptions::fake();
        reminderUseZone('Africa/Freetown', 2026, 7, 20, 9);
        [$therapist, $profile] = reminderTherapist();
        $appointment = reminderAppointment($therapist, reminderPatient($therapist), [
            'date' => '2026-07-22',
            'time' => '09:00:00',
            'duration' => 45,
            'timezone' => 'Bogus/Zone',
        ]);

        $this->actingAs($therapist);
        $events = Livewire::test(Appointments::class)->instance()->getCalendarEvents('2026-07-22', '2026-07-23');
        $payload = AppointmentDetailPayload::fromModel($appointment);
        $pdf = app(ExportAppointmentsDayPdfAction::class)->execute(
            (int) $therapist->id,
            'Maya Haddad',
            Carbon::parse('2026-07-22'),
        );

        expect($events)->toHaveCount(1)
            ->and($events[0]['start'])->toBe('2026-07-22T09:00:00')
            ->and($payload['timeLabel'])->toBe('9:00 AM GMT')
            ->and($payload['timezoneIana'])->toBe('Africa/Freetown')
            ->and(TherapistTimezone::formatClock24($appointment))->toBe('09:00 GMT')
            ->and(TherapistTimezone::formatTimeRange($appointment))->toBe('09:00–09:45 GMT')
            ->and(TherapistTimezone::caption($appointment))->toBe('Freetown (GMT)')
            ->and($pdf->contents)->not->toBe('');

        Exceptions::assertReportedCount(1);
        Exceptions::assertReported(InvalidAppointmentTimezoneException::class);
        expect($profile->fresh()->timezone)->toBe('Africa/Freetown');
    });
});
