<?php

declare(strict_types=1);

/**
 * Closing QA matrix coverage for reminder timing + variable content together.
 * All sends go through RecordingAppointmentReminderChannel — no live Twilio.
 */

use App\Console\Commands\SendFixedTimeAppointmentRemindersCommand;
use App\Core\Logging\LogRedactor;
use App\Domains\Appointments\Actions\RescheduleAppointmentAction;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Exceptions\InvalidStatusTransitionException;
use App\Domains\Appointments\Interface\Services\IAppointmentReminderService;
use App\Domains\Appointments\Interface\Services\IAppointmentService;
use App\Domains\Appointments\Jobs\CloseAppointmentAtEndTimeJob;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Actions\UpdateTherapistReminderTimingAction;
use App\Domains\Therapists\DTO\UpdateTherapistReminderTimingData;
use App\Domains\Therapists\Enums\ReminderMode;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

function qaUpdateData(AppointmentSchedule $appointment, array $overrides = []): UpdateAppointmentData
{
    $time = $overrides['time'] ?? (string) $appointment->time;
    if (strlen($time) === 5) {
        $time .= ':00';
    }

    return new UpdateAppointmentData(
        appointmentId: (int) $appointment->id,
        date: $overrides['date'] ?? $appointment->date->format('Y-m-d'),
        time: $time,
        duration: $overrides['duration'] ?? (int) $appointment->duration,
        type: $overrides['type'] ?? $appointment->type,
        injuryId: $overrides['injuryId'] ?? null,
        notes: $overrides['notes'] ?? $appointment->notes,
        locationType: $overrides['locationType'] ?? $appointment->location_type,
        therapistLocationId: array_key_exists('therapistLocationId', $overrides)
            ? $overrides['therapistLocationId']
            : ($appointment->therapist_location_id !== null ? (int) $appointment->therapist_location_id : null),
        updatePatient: $overrides['updatePatient'] ?? false,
        patientId: $overrides['patientId'] ?? null,
        guestPatientName: $overrides['guestPatientName'] ?? null,
    );
}

beforeEach(function (): void {
    reminderBootstrapTestClock();
    $this->channel = reminderBindRecordingChannel();
});

afterEach(function (): void {
    Carbon::setTestNow();
    Mockery::close();
});

describe('C-04 C-09 fixed-time create around the batch clock', function (): void {
    it('C-04 waits for the same-day batch when a later slot is created before cutoff', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 7, 30, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);

        $appointment = app(IAppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-22', '15:00:00'),
        );

        expect($appointment->reminder_job_id)->toBeNull()
            ->and($appointment->reminder_sent_at)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);

        Carbon::setTestNow(Carbon::create(2026, 7, 22, 8, 0, 0, 'Asia/Beirut'));
        Queue::fake();

        $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)->assertSuccessful();

        $fresh = $appointment->fresh();
        expect($fresh->reminder_job_id)->not->toBeNull()
            ->and($fresh->reminder_sent_at)->toBeNull();
        assertSingleReminderJobDelayedAt('2026-07-22 08:10:00');
        expect(AuditLog::query()->where('action', 'reminder.armed')->where('new_values->trigger', 'fixed_time_batch')->count())->toBe(1);
    });

    it('C-09 does not double-arm when created one minute before then after the batch minute', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 7, 59, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);

        $before = app(IAppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-22', '15:00:00'),
        );
        expect($before->reminder_job_id)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);

        Carbon::setTestNow(Carbon::create(2026, 7, 22, 8, 0, 0, 'Asia/Beirut'));
        Queue::fake();
        $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)->assertSuccessful();
        expect($before->fresh()->reminder_job_id)->not->toBeNull();
        Queue::assertPushed(SendAppointmentReminderJob::class, 1);

        Carbon::setTestNow(Carbon::create(2026, 7, 22, 8, 1, 0, 'Asia/Beirut'));
        Queue::fake();
        $after = app(IAppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-22', '16:00:00'),
        );

        expect($after->reminder_job_id)->not->toBeNull()
            ->and($before->fresh()->reminder_job_id)->not->toBe($after->reminder_job_id);
        assertSingleReminderJobDelayedAt('2026-07-22 08:11:00');
        expect(AuditLog::query()->where('action', 'reminder.armed_immediate_fixed_time_fallback')->count())->toBe(1);
    });
});

describe('C-07 C-08 create guards on both modes', function (): void {
    it('C-07 does not arm or crash when created with a start already in the past on a fixed-time therapist', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);

        $appointment = app(IAppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-22', '08:00:00'),
        );

        expect($appointment->reminder_job_id)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });

    it('C-08 never arms a walk-in on a fixed-time therapist', function (): void {
        [$therapist] = reminderFixedTimeTherapist('08:00:00');

        $appointment = app(IAppointmentService::class)->create(
            reminderCreateData($therapist, null, '2026-07-26', '14:30:00'),
        );

        expect($appointment->patient_id)->toBeNull()
            ->and($appointment->reminder_job_id)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
        expect(AuditLog::query()->where('action', 'like', 'reminder.%')->count())->toBe(0);
    });
});

describe('X-02 X-03 X-05 cancel on both modes', function (): void {
    it('X-02 cancel before send while waiting for the fixed-time batch is skipped by the next batch', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 7, 30, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);
        $service = app(IAppointmentService::class);

        $appointment = $service->create(
            reminderCreateData($therapist, $patient, '2026-07-22', '15:00:00'),
        );
        expect($appointment->reminder_job_id)->toBeNull();

        $service->cancel($appointment->id, $therapist->id);
        expect($appointment->fresh()->status)->toBe(AppointmentStatus::Cancelled)
            ->and($appointment->fresh()->reminder_job_id)->toBeNull();

        Carbon::setTestNow(Carbon::create(2026, 7, 22, 8, 0, 0, 'Asia/Beirut'));
        Queue::fake();
        $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)->assertSuccessful();

        expect($appointment->fresh()->reminder_job_id)->toBeNull()
            ->and($appointment->fresh()->reminder_sent_at)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });

    it('X-03 cancel before send after a fixed-time catch-up arm clears the token so send no-ops', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 9, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);
        $service = app(IAppointmentService::class);

        $appointment = $service->create(
            reminderCreateData($therapist, $patient, '2026-07-22', '15:00:00'),
        );
        $jobId = $appointment->reminder_job_id;
        expect($jobId)->not->toBeNull();

        $service->cancel($appointment->id, $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->toBeNull();
        app(IAppointmentReminderService::class)->send($appointment->id, (string) $jobId, 1);
        expect($this->channel->attempts)->toBe(0);
    });

    it('X-05 cancel of a walk-in with no armed job does not error on either mode', function (string $mode): void {
        [$therapist] = $mode === 'fixed'
            ? reminderFixedTimeTherapist('08:00:00')
            : reminderTherapist();
        $service = app(IAppointmentService::class);

        $appointment = $service->create(
            reminderCreateData($therapist, null, '2026-07-26', '14:30:00'),
        );
        expect($appointment->reminder_job_id)->toBeNull();

        $service->cancel($appointment->id, $therapist->id);

        expect($appointment->fresh()->status)->toBe(AppointmentStatus::Cancelled)
            ->and($appointment->fresh()->reminder_job_id)->toBeNull();
    })->with(['relative', 'fixed']);
});

describe('D-02 D-03 D-04 delete', function (): void {
    it('D-02 delete before send on a fixed-time waiting row leaves the batch with nothing to queue', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 7, 30, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);
        $service = app(IAppointmentService::class);

        $appointment = $service->create(
            reminderCreateData($therapist, $patient, '2026-07-22', '15:00:00'),
        );
        $id = (int) $appointment->id;
        $service->delete($id, $therapist->id);

        expect(AppointmentSchedule::query()->find($id))->toBeNull();

        Carbon::setTestNow(Carbon::create(2026, 7, 22, 8, 0, 0, 'Asia/Beirut'));
        Queue::fake();
        $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)->assertSuccessful();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });

    it('D-03 delete after send on both modes removes the row without a new job', function (string $mode): void {
        [$therapist] = $mode === 'fixed'
            ? reminderFixedTimeTherapist('08:00:00')
            : reminderTherapist();
        $patient = reminderPatient($therapist);
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-26',
            'reminder_job_id' => null,
            'reminder_sent_at' => now()->subDay(),
        ]);
        $id = (int) $appointment->id;

        app(IAppointmentService::class)->delete($id, $therapist->id);

        expect(AppointmentSchedule::query()->find($id))->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    })->with(['relative', 'fixed']);

    it('D-04 a delayed job for a deleted row no-ops instead of erroring', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $service = app(IAppointmentService::class);
        $appointment = $service->create(
            reminderCreateData($therapist, $patient, '2026-07-26', '14:30:00'),
        );
        $jobId = (string) $appointment->reminder_job_id;
        $id = (int) $appointment->id;

        $service->delete($id, $therapist->id);

        expect(fn () => app(IAppointmentReminderService::class)->send($id, $jobId, 1))
            ->not->toThrow(Throwable::class);
        expect($this->channel->attempts)->toBe(0);
    });
});

describe('R-05 R-06 R-07 R-08 R-09 before send', function (): void {
    it('R-05 relative mode recomputes when moved earlier inside the same calendar day before send', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $appointment = app(IAppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-25', '18:00:00'),
        );
        $oldToken = $appointment->reminder_job_id;
        Queue::fake();

        app(IAppointmentService::class)->update(qaUpdateData($appointment, ['time' => '14:30:00']), $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->not->toBe($oldToken);
        assertSingleReminderJobDelayedAt('2026-07-24 14:30:00');
    });

    it('R-05 fixed-time mode leaves an earlier same-day move waiting when still before the batch', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 7, 30, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);
        $appointment = app(IAppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-22', '15:00:00'),
        );
        expect($appointment->reminder_job_id)->toBeNull();

        app(IAppointmentService::class)->update(qaUpdateData($appointment, ['time' => '12:00:00']), $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });

    it('R-06 relative mode recomputes fresh when moved earlier into the previous calendar day', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $appointment = app(IAppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-26', '14:30:00'),
        );
        Queue::fake();

        app(IAppointmentService::class)->update(qaUpdateData($appointment, ['date' => '2026-07-25']), $therapist->id);

        assertSingleReminderJobDelayedAt('2026-07-24 14:30:00');
        expect($appointment->fresh()->date->format('Y-m-d'))->toBe('2026-07-25');
    });

    it('R-07 multiple reschedules before send leave only the final start armed', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $service = app(IAppointmentService::class);
        $appointment = $service->create(
            reminderCreateData($therapist, $patient, '2026-07-25', '14:30:00'),
        );
        $firstToken = $appointment->reminder_job_id;

        $service->update(qaUpdateData($appointment, ['time' => '16:00:00']), $therapist->id);
        $secondToken = $appointment->fresh()->reminder_job_id;
        Queue::fake();
        $service->update(qaUpdateData($appointment->fresh(), ['date' => '2026-07-26', 'time' => '11:00:00']), $therapist->id);

        $final = $appointment->fresh();
        expect($final->reminder_job_id)->not->toBe($firstToken)
            ->and($final->reminder_job_id)->not->toBe($secondToken);
        assertSingleReminderJobDelayedAt('2026-07-25 11:00:00');

        app(IAppointmentReminderService::class)->send((int) $appointment->id, (string) $firstToken, 1);
        app(IAppointmentReminderService::class)->send((int) $appointment->id, (string) $secondToken, 1);
        expect($this->channel->attempts)->toBe(0);
    });

    it('R-08 calendar drag action and edit-form update produce the same same-day-after-batch catch-up', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 24, 9, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);
        $service = app(IAppointmentService::class);

        $viaForm = $service->create(reminderCreateData($therapist, $patient, '2026-07-27', '15:00:00'));
        $viaDrag = $service->create(reminderCreateData($therapist, $patient, '2026-07-27', '16:00:00'));
        expect($viaForm->reminder_job_id)->toBeNull()
            ->and($viaDrag->reminder_job_id)->toBeNull();

        Queue::fake();
        $service->update(qaUpdateData($viaForm, ['date' => '2026-07-24', 'time' => '15:00:00']), $therapist->id);
        $formJobId = $viaForm->fresh()->reminder_job_id;

        Queue::fake();
        app(RescheduleAppointmentAction::class)->execute(
            qaUpdateData($viaDrag, ['date' => '2026-07-24', 'time' => '16:00:00']),
            $therapist->id,
        );
        $dragJobId = $viaDrag->fresh()->reminder_job_id;

        expect($formJobId)->not->toBeNull()
            ->and($dragJobId)->not->toBeNull()
            ->and($formJobId)->not->toBe($dragJobId);
        expect($viaForm->fresh()->reminder_sent_at)->toBeNull()
            ->and($viaDrag->fresh()->reminder_sent_at)->toBeNull();
        expect(AuditLog::query()
            ->where('action', 'reminder.armed_immediate_fixed_time_fallback')
            ->where('new_values->trigger', 'reschedule')
            ->count())->toBe(2);
    });

    it('R-09 duration-only change does not re-arm or resend on either mode', function (string $mode): void {
        [$therapist] = $mode === 'fixed'
            ? reminderFixedTimeTherapist('08:00:00')
            : reminderTherapist();
        $patient = reminderPatient($therapist);
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-26',
            'time' => '14:30:00',
            'duration' => 45,
            'reminder_job_id' => (string) Str::uuid(),
            'reminder_sent_at' => null,
        ]);
        $token = $appointment->reminder_job_id;

        app(IAppointmentService::class)->update(qaUpdateData($appointment, ['duration' => 90]), $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->toBe($token)
            ->and($appointment->fresh()->duration)->toBe(90);
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    })->with(['relative', 'fixed']);
});

describe('R-13 R-14 R-15 after send', function (): void {
    it('R-13 fixed-time after send catch-up arms immediately when the new start lands in today after batch', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 24, 9, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);
        $token = (string) Str::uuid();
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-27',
            'time' => '15:00:00',
            'reminder_job_id' => $token,
            'reminder_sent_at' => now()->subHour(),
        ]);

        app(IAppointmentService::class)->update(
            qaUpdateData($appointment, ['date' => '2026-07-24', 'time' => '16:00:00']),
            $therapist->id,
        );

        $fresh = $appointment->fresh();
        expect($fresh->reminder_sent_at)->toBeNull()
            ->and($fresh->reminder_job_id)->not->toBeNull()
            ->and($fresh->reminder_job_id)->not->toBe($token);
        assertSingleReminderJobDelayedAt('2026-07-24 09:10:00');
        expect(AuditLog::query()->where('action', 'reminder.armed_immediate_fixed_time_fallback')->count())->toBe(1);
    });

    it('R-14 fixed-time does not resend when moved earlier inside the same batch window after send', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 11, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);
        $token = (string) Str::uuid();
        $sentAt = now()->subHour();
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-22',
            'time' => '16:00:00',
            'reminder_job_id' => $token,
            'reminder_sent_at' => $sentAt,
        ]);

        app(IAppointmentService::class)->update(qaUpdateData($appointment, ['time' => '14:00:00']), $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->toBe($token)
            ->and($appointment->fresh()->reminder_sent_at?->equalTo($sentAt))->toBeTrue();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
        expect(AuditLog::query()->where('action', 'reminder.resend_suppressed_same_window')->count())->toBe(1);
    });

    it('R-15 a second same-window move after a cross-window resend does not fire a third send', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $service = app(IAppointmentService::class);
        $token = (string) Str::uuid();
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-25',
            'time' => '14:30:00',
            'reminder_job_id' => $token,
            'reminder_sent_at' => now()->subDay(),
        ]);

        $service->update(qaUpdateData($appointment, ['date' => '2026-07-26']), $therapist->id);
        $afterCross = $appointment->fresh();
        expect($afterCross->reminder_sent_at)->toBeNull()
            ->and($afterCross->reminder_job_id)->not->toBe($token);
        $secondToken = $afterCross->reminder_job_id;

        app(IAppointmentReminderService::class)->send((int) $afterCross->id, (string) $secondToken, 1);
        expect($this->channel->attempts)->toBe(1);
        $sentAt = $afterCross->fresh()->reminder_sent_at;
        expect($sentAt)->not->toBeNull();

        Queue::fake();
        $this->channel->messages = [];
        $this->channel->attempts = 0;

        $service->update(qaUpdateData($afterCross->fresh(), ['time' => '16:00:00']), $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->toBeNull()
            ->and($appointment->fresh()->reminder_sent_at?->equalTo($sentAt))->toBeTrue();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
        expect($this->channel->attempts)->toBe(0);
        expect(AuditLog::query()->where('action', 'reminder.resend_suppressed_same_window')->count())->toBe(1);
    });
});

describe('P-01 P-03 P-05 patient and location without time change', function (): void {
    it('P-01 patient change only before send leaves the original arm untouched on both modes', function (string $mode): void {
        [$therapist] = $mode === 'fixed'
            ? reminderFixedTimeTherapist('08:00:00')
            : reminderTherapist();
        $patient = reminderPatient($therapist);
        $newPatient = reminderPatient($therapist, '+96170222222');
        $service = app(IAppointmentService::class);

        $appointment = $mode === 'fixed'
            ? $service->create(reminderCreateData($therapist, $patient, '2026-07-26', '14:30:00'))
            : $service->create(reminderCreateData($therapist, $patient, '2026-07-26', '14:30:00'));

        $token = $appointment->reminder_job_id;
        if ($mode === 'relative') {
            expect($token)->not->toBeNull();
        }

        Queue::fake();
        $service->update(qaUpdateData($appointment, [
            'updatePatient' => true,
            'patientId' => $newPatient->id,
        ]), $therapist->id);

        $fresh = $appointment->fresh();
        expect($fresh->patient_id)->toBe($newPatient->id)
            ->and($fresh->reminder_job_id)->toBe($token)
            ->and($fresh->reminder_sent_at)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    })->with(['relative', 'fixed']);

    it('P-03 location type change before send uses the new template and variable count at send time', function (): void {
        [$therapist] = reminderTherapist('Maya', 'Haddad');
        $therapist->forceFill(['phone' => '+96170999999'])->save();
        $patient = reminderPatient($therapist);
        $service = app(IAppointmentService::class);

        $appointment = $service->create(reminderCreateData($therapist, $patient, '2026-07-26', '14:30:00'));
        $jobId = (string) $appointment->reminder_job_id;
        expect($appointment->location_type)->toBe(AppointmentLocationType::Clinic);

        $service->update(qaUpdateData($appointment, [
            'locationType' => AppointmentLocationType::Private,
            'therapistLocationId' => null,
        ]), $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->toBe($jobId);

        app(IAppointmentReminderService::class)->send((int) $appointment->id, $jobId, 1);

        expect($this->channel->messages)->toHaveCount(1)
            ->and($this->channel->messages[0]->contentSid)->toBe('HX9d4f143b8247ede750a24492396b45ab')
            ->and($this->channel->messages[0]->variables)->toHaveCount(5)
            ->and($this->channel->messages[0]->variables)->toBe([
                '1' => 'Rana Saleh',
                '2' => 'Jul 26, 2026',
                '3' => '2:30 PM',
                '4' => 'Maya Haddad',
                '5' => '+961 70 999 999',
            ]);
    });

    it('P-05 clinic address change before send is picked up at send and does not resend after send', function (): void {
        [$therapist, $profile] = reminderTherapist('Maya', 'Haddad');
        $location = $profile->locations()->create([
            'name' => 'Hamra',
            'address' => 'Old Address 1',
            'phone' => '+96170123456',
            'is_default' => true,
        ]);
        $patient = reminderPatient($therapist);
        $service = app(IAppointmentService::class);
        $appointment = $service->create(new \App\Domains\Appointments\DTO\CreateAppointmentData(
            therapistId: (int) $therapist->id,
            patientId: $patient->id,
            guestPatientName: null,
            date: '2026-07-26',
            time: '14:30:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
            therapistLocationId: (int) $location->id,
        ));
        $jobId = (string) $appointment->reminder_job_id;

        $location->forceFill(['address' => 'New Address 99'])->save();

        expect($appointment->fresh()->reminder_job_id)->toBe($jobId);
        app(IAppointmentReminderService::class)->send((int) $appointment->id, $jobId, 1);

        expect($this->channel->messages[0]->variables['5'])->toBe('New Address 99');
        $sentAt = $appointment->fresh()->reminder_sent_at;
        expect($sentAt)->not->toBeNull();

        $location->forceFill(['address' => 'Even Newer Address'])->save();
        Queue::fake();
        $this->channel->attempts = 0;
        $this->channel->messages = [];

        $service->update(qaUpdateData($appointment->fresh(), [
            'therapistLocationId' => (int) $location->id,
        ]), $therapist->id);

        expect($appointment->fresh()->reminder_sent_at?->equalTo($sentAt))->toBeTrue();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
        expect($this->channel->attempts)->toBe(0);
    });
});

describe('T-03 T-04 time plus identity at send', function (): void {
    it('T-03 after-send cross-window patient change resends to the new patient phone with fresh variables', function (): void {
        [$therapist] = reminderTherapist('Maya', 'Haddad');
        $therapist->forceFill(['phone' => '+96170999999'])->save();
        $oldPatient = reminderPatient($therapist, '+96170111111');
        $newPatient = reminderPatient($therapist, '+96170222222');
        $newPatient->user->forceFill(['first_name' => 'Karim', 'last_name' => 'Nassar'])->save();
        $token = (string) Str::uuid();
        $appointment = reminderAppointment($therapist, $oldPatient, [
            'date' => '2026-07-25',
            'time' => '14:30:00',
            'reminder_job_id' => $token,
            'reminder_sent_at' => now()->subDay(),
            'location_type' => AppointmentLocationType::Clinic->value,
        ]);

        app(IAppointmentService::class)->update(qaUpdateData($appointment, [
            'date' => '2026-07-26',
            'time' => '16:00:00',
            'updatePatient' => true,
            'patientId' => $newPatient->id,
        ]), $therapist->id);

        $fresh = $appointment->fresh();
        expect($fresh->reminder_sent_at)->toBeNull()
            ->and($fresh->patient_id)->toBe($newPatient->id);
        $newJobId = (string) $fresh->reminder_job_id;

        app(IAppointmentReminderService::class)->send((int) $fresh->id, $newJobId, 1);

        expect($this->channel->messages)->toHaveCount(1)
            ->and($this->channel->messages[0]->to)->toBe('+96170222222')
            ->and($this->channel->messages[0]->to)->not->toBe('+96170111111')
            ->and($this->channel->messages[0]->variables)->toMatchArray([
                '1' => 'Karim Nassar',
                '2' => 'Jul 26, 2026',
                '3' => '4:00 PM',
                '4' => 'Maya Haddad',
            ]);
    });

    it('T-04 after-send cross-window location type change resends with the new template and variable count', function (): void {
        [$therapist] = reminderTherapist('Maya', 'Haddad');
        $therapist->forceFill(['phone' => '+96170999999'])->save();
        $patient = reminderPatient($therapist);
        $token = (string) Str::uuid();
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-25',
            'time' => '14:30:00',
            'reminder_job_id' => $token,
            'reminder_sent_at' => now()->subDay(),
            'location_type' => AppointmentLocationType::Clinic->value,
        ]);

        app(IAppointmentService::class)->update(qaUpdateData($appointment, [
            'date' => '2026-07-26',
            'locationType' => AppointmentLocationType::Private,
            'therapistLocationId' => null,
        ]), $therapist->id);

        $fresh = $appointment->fresh();
        app(IAppointmentReminderService::class)->send((int) $fresh->id, (string) $fresh->reminder_job_id, 1);

        expect($this->channel->messages[0]->contentSid)->toBe('HX9d4f143b8247ede750a24492396b45ab')
            ->and($this->channel->messages[0]->variables)->toHaveCount(5)
            ->and($this->channel->messages[0]->variables)->not->toHaveKey('6')
            ->and($this->channel->messages[0]->variables['2'])->toBe('Jul 26, 2026')
            ->and($this->channel->messages[0]->variables['5'])->toBe('+961 70 999 999');
    });
});

describe('S-03 S-07 S-08 restore and double cancel', function (): void {
    it('S-03 sent then cancelled then restored after a same-window time move does not resend', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $service = app(IAppointmentService::class);
        $sentAt = now()->subDay();
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-26',
            'time' => '14:30:00',
            'reminder_job_id' => null,
            'reminder_sent_at' => $sentAt,
            'status' => AppointmentStatus::Cancelled->value,
        ]);

        $service->update(qaUpdateData($appointment, ['time' => '16:00:00']), $therapist->id);
        $service->revertToScheduled($appointment->id, $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->toBeNull()
            ->and($appointment->fresh()->reminder_sent_at?->equalTo($sentAt))->toBeTrue();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });

    it('S-07 cancelling twice does not raise a reminder cleanup error', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $service = app(IAppointmentService::class);
        $appointment = $service->create(
            reminderCreateData($therapist, $patient, '2026-07-26', '14:30:00'),
        );

        $service->cancel($appointment->id, $therapist->id);
        expect($appointment->fresh()->reminder_job_id)->toBeNull();

        expect(fn () => $service->cancel($appointment->id, $therapist->id))
            ->toThrow(InvalidStatusTransitionException::class);
        expect($appointment->fresh()->reminder_job_id)->toBeNull()
            ->and($appointment->fresh()->status)->toBe(AppointmentStatus::Cancelled);

        app(IAppointmentReminderService::class)->invalidate((int) $appointment->id);
        expect($appointment->fresh()->reminder_job_id)->toBeNull();
    });

    it('S-08 restore at the batch minute then the batch run does not double-arm', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 8, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);
        $service = app(IAppointmentService::class);
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-22',
            'time' => '15:00:00',
            'status' => AppointmentStatus::Cancelled->value,
            'reminder_job_id' => null,
            'reminder_sent_at' => null,
        ]);

        $service->revertToScheduled($appointment->id, $therapist->id);
        $afterRestore = $appointment->fresh()->reminder_job_id;
        expect($afterRestore)->not->toBeNull();

        Queue::fake();
        $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)->assertSuccessful();

        expect($appointment->fresh()->reminder_job_id)->toBe($afterRestore);
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });
});

describe('M-02 M-03 M-04 missed and auto-complete', function (): void {
    it('M-02 marking missed after send leaves reminder_sent_at and does not queue again', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $sentAt = now()->subHours(2);
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-26',
            'reminder_job_id' => null,
            'reminder_sent_at' => $sentAt,
        ]);

        app(IAppointmentService::class)->markNoShow($appointment->id, $therapist->id);

        expect($appointment->fresh()->status)->toBe(AppointmentStatus::Missed)
            ->and($appointment->fresh()->reminder_sent_at?->equalTo($sentAt))->toBeTrue()
            ->and($appointment->fresh()->reminder_job_id)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });

    it('M-03 auto-complete by the end-time job blocks a still-pending reminder send', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $appointment = app(IAppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-26', '14:30:00'),
        );
        $jobId = (string) $appointment->reminder_job_id;
        $closeJobId = (string) $appointment->close_job_id;
        expect($jobId)->not->toBeEmpty()
            ->and($closeJobId)->not->toBeEmpty();

        (new CloseAppointmentAtEndTimeJob((int) $appointment->id, $closeJobId))->handle();

        expect($appointment->fresh()->status)->toBe(AppointmentStatus::Completed);
        app(IAppointmentReminderService::class)->send((int) $appointment->id, $jobId, 1);
        expect($this->channel->attempts)->toBe(0)
            ->and($appointment->fresh()->reminder_sent_at)->toBeNull();
    });

    it('M-04 missed then mark-scheduled is treated like cancel then restore', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $service = app(IAppointmentService::class);
        $appointment = $service->create(
            reminderCreateData($therapist, $patient, '2026-07-26', '14:30:00'),
        );
        $oldToken = $appointment->reminder_job_id;

        $service->markNoShow($appointment->id, $therapist->id);
        expect($appointment->fresh()->reminder_job_id)->toBeNull();

        Queue::fake();
        $service->revertToScheduled($appointment->id, $therapist->id);

        expect($appointment->fresh()->status)->toBe(AppointmentStatus::Scheduled)
            ->and($appointment->fresh()->reminder_job_id)->not->toBeNull()
            ->and($appointment->fresh()->reminder_job_id)->not->toBe($oldToken);
        assertSingleReminderJobDelayedAt('2026-07-25 14:30:00');
    });
});

describe('B-02 B-03 fixed-time batch mechanics', function (): void {
    it('B-02 changing only reminder_time rearms unsent rows without double-sending already-sent ones', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);
        $service = app(IAppointmentService::class);

        $armed = $service->create(reminderCreateData($therapist, $patient, '2026-07-22', '15:00:00'));
        $oldToken = $armed->reminder_job_id;
        expect($oldToken)->not->toBeNull();

        $sentToken = (string) Str::uuid();
        $sentAt = now()->subHour();
        $alreadySent = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-22',
            'time' => '16:00:00',
            'reminder_job_id' => $sentToken,
            'reminder_sent_at' => $sentAt,
        ]);

        Queue::fake();
        app(UpdateTherapistReminderTimingAction::class)->execute(new UpdateTherapistReminderTimingData(
            therapistUserId: (int) $therapist->id,
            reminderMode: ReminderMode::FixedTime,
            reminderTime: '09:00',
        ));

        $armedFresh = $armed->fresh();
        expect($armedFresh->reminder_job_id)->not->toBeNull()
            ->and($armedFresh->reminder_job_id)->not->toBe($oldToken)
            ->and($armedFresh->reminder_sent_at)->toBeNull();
        expect($alreadySent->fresh()->reminder_job_id)->toBe($sentToken)
            ->and($alreadySent->fresh()->reminder_sent_at?->equalTo($sentAt))->toBeTrue();
        Queue::assertPushed(SendAppointmentReminderJob::class, 1);
        expect(AuditLog::query()->where('action', 'therapist.reminder_timing_updated')->count())->toBe(1);
    });

    it('B-03 a queue failure on one batch row does not block the other waiting row', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 8, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);
        $first = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-22',
            'time' => '15:00:00',
            'reminder_job_id' => null,
            'reminder_sent_at' => null,
        ]);
        $second = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-22',
            'time' => '16:00:00',
            'reminder_job_id' => null,
            'reminder_sent_at' => null,
        ]);

        $real = app(IAppointmentReminderService::class);
        $calls = 0;
        $mock = Mockery::mock(IAppointmentReminderService::class);
        $mock->shouldReceive('queueForFixedTimeBatch')
            ->andReturnUsing(function (AppointmentSchedule $appointment) use ($real, &$calls): void {
                $calls++;
                if ($calls === 1) {
                    throw new RuntimeException('Twilio misconfigured');
                }
                $real->queueForFixedTimeBatch($appointment);
            });
        $this->app->instance(IAppointmentReminderService::class, $mock);

        Queue::fake();
        $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)->assertSuccessful();

        $ids = array_filter([
            $first->fresh()->reminder_job_id,
            $second->fresh()->reminder_job_id,
        ]);
        expect($ids)->toHaveCount(1);
        Queue::assertPushed(SendAppointmentReminderJob::class, 1);
    });
});

describe('K-02 mode switch fixed to relative', function (): void {
    it('K-02 switching fixed-time to relative re-evaluates the unsent row through the resolver', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);
        $appointment = app(IAppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-26', '14:30:00'),
        );
        expect($appointment->reminder_job_id)->toBeNull();

        Queue::fake();
        app(UpdateTherapistReminderTimingAction::class)->execute(new UpdateTherapistReminderTimingData(
            therapistUserId: (int) $therapist->id,
            reminderMode: ReminderMode::Relative,
            reminderTime: null,
        ));

        expect($appointment->fresh()->reminder_job_id)->not->toBeNull();
        assertSingleReminderJobDelayedAt('2026-07-25 14:30:00');
        expect(AuditLog::query()->where('action', 'reminder.armed')->where('new_values->trigger', 'settings_rearm')->count())->toBe(1);
    });
});

describe('V-05 V-07 chained content', function (): void {
    it('V-05 sanitizer fills every key when date location and phones are all missing', function (): void {
        [$therapist] = reminderTherapist();
        $therapist->forceFill(['phone' => null])->save();
        $patient = reminderPatient($therapist);
        $appointment = reminderAppointment($therapist, $patient, [
            'location_type' => AppointmentLocationType::Clinic->value,
            'therapist_location_id' => null,
        ]);
        $appointment->date = null;

        $method = new ReflectionMethod(app(IAppointmentReminderService::class), 'buildReminderVariables');
        $method->setAccessible(true);
        $variables = $method->invoke(app(IAppointmentReminderService::class), $appointment, 'Rana Saleh');

        expect($variables)->toHaveCount(6)
            ->and($variables['2'])->toBe('soon')
            ->and($variables['5'])->toBe('Clinic location')
            ->and($variables['6'])->toBe('Contact your clinic')
            ->and(collect($variables)->every(static fn (string $value): bool => trim($value) !== ''))->toBeTrue();
    });

    it('V-07 a rescheduled appointment send uses the new date time patient and location not the original arm snapshot', function (): void {
        [$therapist, $profile] = reminderTherapist('Maya', 'Haddad');
        $therapist->forceFill(['phone' => '+96170999999'])->save();
        $location = $profile->locations()->create([
            'name' => 'New Clinic',
            'address' => 'Rescheduled Address',
            'phone' => '+96170888888',
            'is_default' => true,
        ]);
        $oldPatient = reminderPatient($therapist, '+96170111111');
        $newPatient = reminderPatient($therapist, '+96170222222');
        $newPatient->user->forceFill(['first_name' => 'Karim', 'last_name' => 'Nassar'])->save();
        $service = app(IAppointmentService::class);

        $appointment = $service->create(reminderCreateData($therapist, $oldPatient, '2026-07-25', '14:30:00'));
        $originalJobId = $appointment->reminder_job_id;
        expect($originalJobId)->not->toBeNull();

        $service->update(qaUpdateData($appointment, [
            'date' => '2026-07-26',
            'time' => '16:00:00',
            'locationType' => AppointmentLocationType::Clinic,
            'therapistLocationId' => (int) $location->id,
            'updatePatient' => true,
            'patientId' => $newPatient->id,
        ]), $therapist->id);

        $fresh = $appointment->fresh();
        expect($fresh->reminder_job_id)->not->toBe($originalJobId);
        $newJobId = (string) $fresh->reminder_job_id;

        app(IAppointmentReminderService::class)->send((int) $fresh->id, $newJobId, 1);

        expect($this->channel->messages)->toHaveCount(1)
            ->and($this->channel->messages[0]->to)->toBe('+96170222222')
            ->and($this->channel->messages[0]->variables)->toBe([
                '1' => 'Karim Nassar',
                '2' => 'Jul 26, 2026',
                '3' => '4:00 PM',
                '4' => 'Maya Haddad',
                '5' => 'Rescheduled Address',
                '6' => '+961 70 888 888',
            ]);

        $sent = AuditLog::query()->where('action', 'reminder.sent')->sole();
        expect($sent->new_values['content_variable_2'] ?? null)->toBe('Jul 26, 2026')
            ->and($sent->new_values['content_variables']['2'] ?? null)->toBe('Jul 26, 2026')
            ->and($sent->new_values['content_variables']['3'] ?? null)->toBe('4:00 PM')
            ->and($sent->new_values['content_variables']['5'] ?? null)->toBe(LogRedactor::maskSensitiveSubstrings('Rescheduled Address'))
            ->and($sent->new_values['content_variables']['6'] ?? null)->toBe(LogRedactor::maskPhone('+96170888888'));
    });
});

describe('G-01 G-04 walk-in and historical mode', function (): void {
    it('G-01 walk-in stays unarmed across reschedule restore and mode switch', function (): void {
        [$therapist] = reminderTherapist();
        $service = app(IAppointmentService::class);
        $walkIn = $service->create(reminderCreateData($therapist, null, '2026-07-26', '14:30:00'));
        expect($walkIn->reminder_job_id)->toBeNull();

        $service->update(qaUpdateData($walkIn, ['date' => '2026-07-27', 'time' => '16:00:00']), $therapist->id);
        expect($walkIn->fresh()->reminder_job_id)->toBeNull();

        $service->cancel($walkIn->id, $therapist->id);
        $service->revertToScheduled($walkIn->id, $therapist->id);
        expect($walkIn->fresh()->reminder_job_id)->toBeNull();

        app(UpdateTherapistReminderTimingAction::class)->execute(new UpdateTherapistReminderTimingData(
            therapistUserId: (int) $therapist->id,
            reminderMode: ReminderMode::FixedTime,
            reminderTime: '08:00',
        ));
        expect($walkIn->fresh()->reminder_job_id)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });

    it('G-04 appointments created under successive modes resolve only under the live mode at re-arm', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $service = app(IAppointmentService::class);

        $createdRelative = $service->create(reminderCreateData($therapist, $patient, '2026-07-26', '14:30:00'));
        expect($createdRelative->reminder_job_id)->not->toBeNull();

        app(UpdateTherapistReminderTimingAction::class)->execute(new UpdateTherapistReminderTimingData(
            therapistUserId: (int) $therapist->id,
            reminderMode: ReminderMode::FixedTime,
            reminderTime: '08:00',
        ));
        expect($createdRelative->fresh()->reminder_job_id)->toBeNull();

        Queue::fake();
        $createdFixed = $service->create(reminderCreateData($therapist, $patient, '2026-07-27', '11:00:00'));
        expect($createdFixed->reminder_job_id)->toBeNull();

        Queue::fake();
        app(UpdateTherapistReminderTimingAction::class)->execute(new UpdateTherapistReminderTimingData(
            therapistUserId: (int) $therapist->id,
            reminderMode: ReminderMode::Relative,
            reminderTime: null,
        ));

        expect($createdRelative->fresh()->reminder_job_id)->not->toBeNull()
            ->and($createdFixed->fresh()->reminder_job_id)->not->toBeNull();
        Queue::assertPushed(SendAppointmentReminderJob::class, 2);
        expect(AuditLog::query()->where('action', 'reminder.armed')->where('new_values->trigger', 'settings_rearm')->count())->toBe(2);
    });
});
