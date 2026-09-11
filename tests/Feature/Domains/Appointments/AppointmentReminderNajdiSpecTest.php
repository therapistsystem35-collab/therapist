<?php

declare(strict_types=1);

/**
 * Najdi-confirmed appointment reminder spec (phase 2).
 *
 * These tests encode TARGET behavior for resolveSendInstant(), batch skip-if-armed,
 * and window-based reschedule/restore suppression. They are expected to fail until
 * phase 2 implementation lands. Legacy assertions in AppointmentReminderTest.php
 * will be updated in the same change set (see docs/najdi/audits/reminder-phase2-test-plan.md).
 */

use App\Console\Commands\SendFixedTimeAppointmentRemindersCommand;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Interface\Services\IAppointmentReminderService;
use App\Domains\Appointments\Interface\Services\IAppointmentService;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Therapists\Enums\ReminderMode;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function (): void {
    reminderBootstrapTestClock();
    $this->channel = reminderBindRecordingChannel();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

describe('Najdi spec — relative mode create', function (): void {
    it('arms at start minus 24 hours when created with three days of lead time', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);

        $appointment = app(IAppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-24', '14:30:00'),
        );

        expect($appointment->reminder_job_id)->not->toBeNull();
        assertSingleReminderJobDelayedAt('2026-07-23 14:30:00');
    });

    it('arms at now plus 10 minutes when created with 18 hours of lead time', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);

        $appointment = app(IAppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-23', '04:00:00'),
        );

        expect($appointment->reminder_job_id)->not->toBeNull();
        assertSingleReminderJobDelayedAt('2026-07-22 10:10:00');
        expect(\App\Domains\System_Loggings\Models\AuditLog::query()
            ->where('action', 'reminder.skipped_less_than_24h')->count())->toBe(0);
    });

    it('arms immediately when created with five minutes of lead time', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);

        $appointment = app(IAppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-22', '10:05:00'),
        );

        expect($appointment->reminder_job_id)->not->toBeNull();
        assertReminderJobDelayedImmediately();
    });

    it('does not arm when the appointment start is already in the past', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);

        $appointment = app(IAppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-22', '08:00:00'),
        );

        expect($appointment->reminder_job_id)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });
});

describe('Najdi spec — fixed-time mode create', function (): void {
    it('arms at now plus 10 minutes when created same day after the batch time', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 9, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);

        $appointment = app(IAppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-22', '15:00:00'),
        );

        expect($appointment->reminder_job_id)->not->toBeNull();
        assertSingleReminderJobDelayedAt('2026-07-22 09:10:00');
    });

    it('does not arm immediately when created for tomorrow inside the next batch window', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 9, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);

        $appointment = app(IAppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-23', '15:00:00'),
        );

        expect($appointment->reminder_job_id)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });

    it('arms immediately when created with less than 10 minutes before start after batch time', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('09:00:00');
        $patient = reminderPatient($therapist);

        $appointment = app(IAppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-22', '10:07:00'),
        );

        expect($appointment->reminder_job_id)->not->toBeNull();
        assertReminderJobDelayedImmediately();
        expect(\App\Domains\System_Loggings\Models\AuditLog::query()
            ->where('action', 'reminder.skipped_fixed_time_too_soon')->count())->toBe(0);
    });

    it('waits for the batch before cutoff then sends immediately when under 10 minutes at batch run', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 7, 55, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);

        $appointment = app(IAppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-22', '08:05:00'),
        );

        expect($appointment->fresh()->reminder_job_id)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);

        Carbon::setTestNow(Carbon::create(2026, 7, 22, 8, 0, 0, 'Asia/Beirut'));
        Queue::fake();

        $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)->assertSuccessful();

        expect($appointment->fresh()->reminder_job_id)->not->toBeNull();
        assertReminderJobDelayedImmediately();
    });

    it('queues only the waiting row when one appointment was already armed and one is still waiting', function (): void {
        Carbon::setTestNow(Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('10:00:00');
        $patient = reminderPatient($therapist);
        $armedToken = (string) Str::uuid();

        $alreadyArmed = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-22',
            'time' => '15:00:00',
            'reminder_job_id' => $armedToken,
            'reminder_sent_at' => null,
        ]);

        $waiting = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-22',
            'time' => '16:00:00',
            'reminder_job_id' => null,
            'reminder_sent_at' => null,
        ]);

        Queue::fake();

        $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)->assertSuccessful();

        expect($alreadyArmed->fresh()->reminder_job_id)->toBe($armedToken)
            ->and($waiting->fresh()->reminder_job_id)->not->toBeNull()
            ->and($waiting->fresh()->reminder_job_id)->not->toBe($armedToken);

        Queue::assertPushed(SendAppointmentReminderJob::class, 1);
        Queue::assertPushed(SendAppointmentReminderJob::class, fn (SendAppointmentReminderJob $job): bool => $job->appointmentId === $waiting->id);
    });

    it('does not double-arm in the batch when reminder_job_id is already set', function (): void {
        Carbon::setTestNow(Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('10:00:00');
        $patient = reminderPatient($therapist);
        $existingToken = (string) Str::uuid();

        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-22',
            'time' => '15:00:00',
            'reminder_job_id' => $existingToken,
            'reminder_sent_at' => null,
        ]);

        Queue::fake();

        $this->artisan(SendFixedTimeAppointmentRemindersCommand::class)->assertSuccessful();

        expect($appointment->fresh()->reminder_job_id)->toBe($existingToken);
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });
});

describe('Najdi spec — reschedule before send', function (): void {
    it('relative mode recomputes to new start minus 24 hours within the same calendar window', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-25',
            'time' => '14:30:00',
            'reminder_job_id' => (string) Str::uuid(),
        ]);

        app(IAppointmentService::class)->update(new UpdateAppointmentData(
            appointmentId: $appointment->id,
            date: '2026-07-25',
            time: '18:00:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        ), $therapist->id);

        assertSingleReminderJobDelayedAt('2026-07-24 18:00:00');
    });

    it('fixed-time mode leaves a same-batch-window move waiting without an immediate catch-up job before batch', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 7, 30, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-22',
            'time' => '11:00:00',
            'reminder_job_id' => (string) Str::uuid(),
        ]);

        app(IAppointmentService::class)->update(new UpdateAppointmentData(
            appointmentId: $appointment->id,
            date: '2026-07-22',
            time: '12:00:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        ), $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });

    it('relative mode recomputes fresh when crossing to the next calendar day', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-25',
            'time' => '14:30:00',
            'reminder_job_id' => (string) Str::uuid(),
        ]);

        app(IAppointmentService::class)->update(new UpdateAppointmentData(
            appointmentId: $appointment->id,
            date: '2026-07-26',
            time: '14:30:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        ), $therapist->id);

        assertSingleReminderJobDelayedAt('2026-07-25 14:30:00');
    });

    it('fixed-time mode waits for the next batch when rescheduled into the next batch cycle', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 9, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-22',
            'time' => '15:00:00',
            'reminder_job_id' => (string) Str::uuid(),
        ]);

        app(IAppointmentService::class)->update(new UpdateAppointmentData(
            appointmentId: $appointment->id,
            date: '2026-07-23',
            time: '15:00:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        ), $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });

    it('fixed-time mode catch-up immediately when reschedule lands in the current window after batch time', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 9, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-23',
            'time' => '15:00:00',
            'reminder_job_id' => (string) Str::uuid(),
        ]);

        app(IAppointmentService::class)->update(new UpdateAppointmentData(
            appointmentId: $appointment->id,
            date: '2026-07-22',
            time: '15:00:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        ), $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->not->toBeNull();
        assertSingleReminderJobDelayedAt('2026-07-22 09:10:00');
    });

    it('fixed-time mode catch-up at now plus 10 minutes when rescheduled from a far future day to today after batch', function (): void {
        // Friday 9am; batch at 8am already ran. Monday 3pm → today (Friday) 3pm; never armed.
        reminderBootstrapTestClock(Carbon::create(2026, 7, 24, 9, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);

        $appointment = app(IAppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-27', '15:00:00'),
        );

        expect($appointment->fresh()->reminder_job_id)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);

        app(IAppointmentService::class)->update(new UpdateAppointmentData(
            appointmentId: $appointment->id,
            date: '2026-07-24',
            time: '15:00:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        ), $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->not->toBeNull();
        assertSingleReminderJobDelayedAt('2026-07-24 09:10:00');
        expect(\App\Domains\System_Loggings\Models\AuditLog::query()
            ->where('action', 'reminder.armed_immediate_fixed_time_fallback')
            ->where('new_values->trigger', 'reschedule')
            ->count())->toBe(1);
    });

    it('fixed-time mode catch-up immediately when rescheduled from far out into under ten minutes before start', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 24, 9, 58, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);

        $appointment = app(IAppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-27', '15:00:00'),
        );

        expect($appointment->fresh()->reminder_job_id)->toBeNull();

        app(IAppointmentService::class)->update(new UpdateAppointmentData(
            appointmentId: $appointment->id,
            date: '2026-07-24',
            time: '10:05:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        ), $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->not->toBeNull();
        assertReminderJobDelayedImmediately();
    });

    it('recomputes before send when patient and time change together and the reminder window changed', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $newPatient = reminderPatient($therapist, '+96170222222');
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-25',
            'time' => '14:30:00',
            'reminder_job_id' => (string) Str::uuid(),
        ]);

        app(IAppointmentService::class)->update(new UpdateAppointmentData(
            appointmentId: $appointment->id,
            date: '2026-07-26',
            time: '16:00:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
            updatePatient: true,
            patientId: $newPatient->id,
        ), $therapist->id);

        assertSingleReminderJobDelayedAt('2026-07-25 16:00:00');
    });
});

describe('Najdi spec — reschedule after send', function (): void {
    it('relative mode does not resend when moved within the same calendar day window', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $token = (string) Str::uuid();
        $sentAt = now()->subHours(2);
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-25',
            'time' => '14:30:00',
            'reminder_job_id' => $token,
            'reminder_sent_at' => $sentAt,
        ]);

        app(IAppointmentService::class)->update(new UpdateAppointmentData(
            appointmentId: $appointment->id,
            date: '2026-07-25',
            time: '16:00:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        ), $therapist->id);

        $fresh = $appointment->fresh();
        expect($fresh->reminder_job_id)->toBe($token)
            ->and($fresh->reminder_sent_at?->equalTo($sentAt))->toBeTrue();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });

    it('fixed-time mode does not resend when moved within the same batch window after send', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 11, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);
        $token = (string) Str::uuid();
        $sentAt = now()->subHour();
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-22',
            'time' => '14:00:00',
            'reminder_job_id' => $token,
            'reminder_sent_at' => $sentAt,
        ]);

        app(IAppointmentService::class)->update(new UpdateAppointmentData(
            appointmentId: $appointment->id,
            date: '2026-07-22',
            time: '15:00:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        ), $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->toBe($token);
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });

    it('relative mode resends when crossing into the next calendar day window', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $token = (string) Str::uuid();
        $sentAt = now()->subDay();
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-25',
            'time' => '14:30:00',
            'reminder_job_id' => $token,
            'reminder_sent_at' => $sentAt,
        ]);

        app(IAppointmentService::class)->update(new UpdateAppointmentData(
            appointmentId: $appointment->id,
            date: '2026-07-26',
            time: '14:30:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        ), $therapist->id);

        expect($appointment->fresh()->reminder_sent_at)->toBeNull()
            ->and($appointment->fresh()->reminder_job_id)->not->toBe($token);
        Queue::assertPushed(SendAppointmentReminderJob::class);
    });

    it('fixed-time mode resends when crossing into the next batch cycle', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 11, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);
        $token = (string) Str::uuid();
        $sentAt = now()->subHour();
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-22',
            'time' => '14:00:00',
            'reminder_job_id' => $token,
            'reminder_sent_at' => $sentAt,
        ]);

        app(IAppointmentService::class)->update(new UpdateAppointmentData(
            appointmentId: $appointment->id,
            date: '2026-07-23',
            time: '14:00:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        ), $therapist->id);

        expect($appointment->fresh()->reminder_sent_at)->toBeNull()
            ->and($appointment->fresh()->reminder_job_id)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });

    it('does not resend when moved earlier but still inside the same relative calendar window', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $token = (string) Str::uuid();
        $sentAt = now()->subHours(3);
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-25',
            'time' => '16:00:00',
            'reminder_job_id' => $token,
            'reminder_sent_at' => $sentAt,
        ]);

        app(IAppointmentService::class)->update(new UpdateAppointmentData(
            appointmentId: $appointment->id,
            date: '2026-07-25',
            time: '14:30:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        ), $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->toBe($token);
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });

    it('does not resend after send when patient and time change stay inside the same window', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $newPatient = reminderPatient($therapist, '+96170222222');
        $token = (string) Str::uuid();
        $sentAt = now()->subHours(2);
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-25',
            'time' => '14:30:00',
            'reminder_job_id' => $token,
            'reminder_sent_at' => $sentAt,
        ]);

        app(IAppointmentService::class)->update(new UpdateAppointmentData(
            appointmentId: $appointment->id,
            date: '2026-07-25',
            time: '16:00:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
            updatePatient: true,
            patientId: $newPatient->id,
        ), $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->toBe($token);
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });
});

describe('Najdi spec — restore after cancel', function (): void {
    it('does not resend when restored to scheduled with an unchanged start after a prior send', function (): void {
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

        $service->revertToScheduled($appointment->id, $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->toBeNull()
            ->and($appointment->fresh()->reminder_sent_at?->equalTo($sentAt))->toBeTrue();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });

    it('resends through the resolver when restored after start moved into the next window', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 9, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderFixedTimeTherapist('08:00:00');
        $patient = reminderPatient($therapist);
        $service = app(IAppointmentService::class);
        $reminder = app(IAppointmentReminderService::class);
        $jobId = (string) Str::uuid();
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-22',
            'time' => '15:00:00',
            'reminder_job_id' => $jobId,
            'reminder_sent_at' => now()->subHour(),
            'status' => AppointmentStatus::Cancelled->value,
        ]);

        $service->update(new UpdateAppointmentData(
            appointmentId: $appointment->id,
            date: '2026-07-23',
            time: '15:00:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        ), $therapist->id);

        $service->revertToScheduled($appointment->id, $therapist->id);

        expect($appointment->fresh()->reminder_sent_at)->toBeNull()
            ->and($appointment->fresh()->reminder_job_id)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });

    it('arms normally through the resolver when cancelled before send then restored', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $service = app(IAppointmentService::class);
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-26',
            'time' => '14:30:00',
            'status' => AppointmentStatus::Cancelled->value,
            'reminder_job_id' => null,
            'reminder_sent_at' => null,
        ]);

        $service->revertToScheduled($appointment->id, $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->not->toBeNull();
        assertSingleReminderJobDelayedAt('2026-07-25 14:30:00');
    });

    it('arms immediately when restored before send with a start under ten minutes away', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $service = app(IAppointmentService::class);
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-22',
            'time' => '10:07:00',
            'status' => AppointmentStatus::Cancelled->value,
            'reminder_job_id' => null,
            'reminder_sent_at' => null,
        ]);

        $service->revertToScheduled($appointment->id, $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->not->toBeNull();
        assertReminderJobDelayedImmediately();
    });

    it('does not arm when restored before send with a start already in the past', function (): void {
        reminderBootstrapTestClock(Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut'));
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $service = app(IAppointmentService::class);
        $appointment = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-22',
            'time' => '09:30:00',
            'duration' => 45,
            'status' => AppointmentStatus::Cancelled->value,
            'reminder_job_id' => null,
            'reminder_sent_at' => null,
        ]);

        $service->revertToScheduled($appointment->id, $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });
});

describe('Najdi spec — regression guards', function (): void {
    it('never arms walk-ins on create or when switched to walk-in on reschedule', function (): void {
        [$therapist] = reminderTherapist();

        $walkIn = app(IAppointmentService::class)->create(
            reminderCreateData($therapist, null, '2026-07-26'),
        );
        expect($walkIn->reminder_job_id)->toBeNull();

        $patient = reminderPatient($therapist);
        $linked = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-26',
            'time' => '14:30:00',
            'reminder_job_id' => (string) Str::uuid(),
        ]);

        app(IAppointmentService::class)->update(new UpdateAppointmentData(
            appointmentId: $linked->id,
            date: '2026-07-26',
            time: '14:30:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
            updatePatient: true,
            patientId: null,
            guestPatientName: 'Walk In Guest',
        ), $therapist->id);

        expect($linked->fresh()->reminder_job_id)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });

    it('clears pending work on cancel before send and never fires later', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $jobId = (string) Str::uuid();
        $appointment = reminderAppointment($therapist, $patient, ['reminder_job_id' => $jobId]);
        $service = app(IAppointmentService::class);

        $service->cancel($appointment->id, $therapist->id);
        app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);

        expect($this->channel->attempts)->toBe(0);
    });

    it('is a no-op on cancel after send', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $sentAt = now()->subDay();
        $appointment = reminderAppointment($therapist, $patient, [
            'reminder_sent_at' => $sentAt,
            'reminder_job_id' => null,
        ]);
        app(IAppointmentService::class)->cancel($appointment->id, $therapist->id);

        expect($appointment->fresh()->reminder_sent_at?->equalTo($sentAt))->toBeTrue();
    });

    it('invalidates before delete so nothing fires for deleted rows', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $jobId = (string) Str::uuid();
        $appointment = reminderAppointment($therapist, $patient, ['reminder_job_id' => $jobId]);
        app(IAppointmentService::class)->delete($appointment->id, $therapist->id);

        app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);
        expect($this->channel->attempts)->toBe(0);
    });

    it('does not resend on patient-only or location-only edits regardless of prior send', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $newPatient = reminderPatient($therapist, '+96170333333');
        $token = (string) Str::uuid();
        $sentAt = now()->subDay();
        $appointment = reminderAppointment($therapist, $patient, [
            'reminder_job_id' => $token,
            'reminder_sent_at' => $sentAt,
            'location_type' => AppointmentLocationType::Clinic->value,
        ]);

        app(IAppointmentService::class)->update(new UpdateAppointmentData(
            appointmentId: $appointment->id,
            date: '2026-08-01',
            time: '14:30:00',
            duration: 90,
            type: AppointmentType::ReAssessment,
            injuryId: null,
            notes: 'Patient swap only',
            locationType: AppointmentLocationType::Private,
            updatePatient: true,
            patientId: $newPatient->id,
        ), $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->toBe($token)
            ->and($appointment->fresh()->reminder_sent_at?->equalTo($sentAt))->toBeTrue();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });

    it('blocks reminder send after missed or complete before the scheduled fire time', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $jobId = (string) Str::uuid();
        $missed = reminderAppointment($therapist, $patient, ['reminder_job_id' => $jobId]);
        $completed = reminderAppointment($therapist, $patient, ['reminder_job_id' => $jobId]);
        $service = app(IAppointmentService::class);
        $reminder = app(IAppointmentReminderService::class);

        $service->markNoShow($missed->id, $therapist->id);
        $service->complete($completed->id, $therapist->id);

        $reminder->send($missed->id, $jobId, 1);
        $reminder->send($completed->id, $jobId, 1);

        expect($this->channel->attempts)->toBe(0);
    });
});
