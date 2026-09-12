<?php

declare(strict_types=1);

use App\Core\Logging\LogRedactor;
use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderRepository;
use App\Domains\Appointments\Interface\Services\IAppointmentReminderRecipientResolver;
use App\Domains\Appointments\Interface\Services\IAppointmentReminderService;
use App\Domains\Appointments\Services\ReconcileStuckReminderClaimsService;
use App\Domains\Appointments\Interface\Services\IAppointmentService;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Settings\Interface\Services\IAdminSettingService;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Actions\UpdateTherapistReminderTimingAction;
use App\Domains\Therapists\DTO\UpdateTherapistReminderTimingData;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Settings;
use Carbon\Carbon;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Twilio\Exceptions\TwilioException;

require_once __DIR__.'/Support/AppointmentReminderTestHelpers.php';

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut'));
    config([
        'app.timezone' => 'Asia/Beirut',
        'services.twilio.whatsapp_appointment_reminder_template' => 'HXfea8bae2f376b88e6c789c5d7b207e7a',
        'services.twilio.whatsapp_appointment_reminder_private_template' => 'HX9d4f143b8247ede750a24492396b45ab',
    ]);
    Queue::fake();

    $this->channel = new RecordingAppointmentReminderChannel;
    $this->app->instance(IMessageChannel::class, $this->channel);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('arms a matching delayed reminder for a linked appointment more than 24 hours away', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);

    $appointment = app(IAppointmentService::class)->create(
        reminderCreateData($therapist, $patient, '2026-07-24'),
    );

    expect($appointment->reminder_job_id)->not->toBeNull()
        ->and($appointment->reminder_sent_at)->toBeNull();

    Queue::assertPushed(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use ($appointment): bool {
        return $job->appointmentId === $appointment->id
            && $job->jobId === $appointment->reminder_job_id
            && $job->delay?->format('Y-m-d H:i:s') === '2026-07-23 14:30:00';
    });

    expect(AuditLog::query()->where('action', 'reminder.armed')->count())->toBe(1);
});

it('treats exactly 24 hours as eligible', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);

    $appointment = app(IAppointmentService::class)->create(
        reminderCreateData($therapist, $patient, '2026-07-23', '10:00:00'),
    );

    expect($appointment->reminder_job_id)->not->toBeNull();
    Queue::assertPushed(SendAppointmentReminderJob::class);
});

it('arms at now plus 10 minutes when created less than 24 hours away', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $expectedSendAt = now()->copy()->addMinutes(10);

    $appointment = app(IAppointmentService::class)->create(
        reminderCreateData($therapist, $patient, '2026-07-23', '09:59:00'),
    );

    expect($appointment->reminder_job_id)->not->toBeNull();
    Queue::assertPushed(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use ($appointment, $expectedSendAt): bool {
        return $job->appointmentId === $appointment->id
            && $job->delay?->format('Y-m-d H:i:s') === $expectedSendAt->format('Y-m-d H:i:s');
    });
});

it('arms at start minus 24 hours when that instant is still in the future', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $expectedSendAt = Carbon::create(2026, 7, 22, 10, 5, 0, 'Asia/Beirut');

    $appointment = app(IAppointmentService::class)->create(
        reminderCreateData($therapist, $patient, '2026-07-23', '10:05:00'),
    );

    expect($appointment->reminder_job_id)->not->toBeNull()
        ->and($appointment->reminder_sent_at)->toBeNull();

    Queue::assertPushed(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use ($appointment, $expectedSendAt): bool {
        return $job->appointmentId === $appointment->id
            && $job->jobId === $appointment->reminder_job_id
            && $job->afterCommit === true
            && $job->delay?->format('Y-m-d H:i:s') === $expectedSendAt->format('Y-m-d H:i:s');
    });

    $armed = AuditLog::query()->where('action', 'reminder.armed')->sole();
    expect($armed->new_values['appointment_id'] ?? null)->toBe($appointment->id)
        ->and($armed->new_values['trigger'] ?? null)->toBe('create')
        ->and($armed->new_values['remind_at'] ?? null)->toBe($expectedSendAt->toIso8601String())
        ->and(AuditLog::query()->where('action', 'reminder.skipped_less_than_24h')->count())->toBe(0);
});

it('never arms or audits reminder work for a walk-in appointment', function (): void {
    [$therapist] = reminderTherapist();

    $appointment = app(IAppointmentService::class)->create(
        reminderCreateData($therapist, null, '2026-07-25'),
    );

    expect($appointment->patient_id)->toBeNull()
        ->and($appointment->reminder_job_id)->toBeNull();
    Queue::assertNotPushed(SendAppointmentReminderJob::class);
    expect(AuditLog::query()->where('action', 'like', 'reminder.%')->count())->toBe(0);
});

it('invalidates the old token and re-arms after a date or time reschedule', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $oldToken = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-25',
        'reminder_job_id' => $oldToken,
        'reminder_sent_at' => now()->subDay(),
    ]);

    app(IAppointmentService::class)->update(new UpdateAppointmentData(
        appointmentId: $appointment->id,
        date: '2026-07-26',
        time: '16:00:00',
        duration: 45,
        type: AppointmentType::FollowUp,
        injuryId: null,
        notes: 'Moved',
        locationType: AppointmentLocationType::Clinic,
    ), $therapist->id);

    $fresh = $appointment->fresh();
    expect($fresh->reminder_job_id)->not->toBeNull()
        ->and($fresh->reminder_job_id)->not->toBe($oldToken)
        ->and($fresh->reminder_sent_at)->toBeNull();

    Queue::assertPushed(SendAppointmentReminderJob::class, fn (SendAppointmentReminderJob $job): bool => $job->appointmentId === $appointment->id && $job->jobId === $fresh->reminder_job_id
    );
});

it('suppresses a same-day time nudge after the reminder was sent', function (): void {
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
    $audit = AuditLog::query()->where('action', 'reminder.resend_suppressed_same_window')->sole();

    expect($fresh->reminder_job_id)->toBe($token)
        ->and($fresh->reminder_sent_at?->equalTo($sentAt))->toBeTrue()
        ->and($audit->new_values)->toMatchArray([
            'appointment_id' => $appointment->id,
            'original_date' => '2026-07-25',
            'original_time' => '14:30:00',
            'updated_date' => '2026-07-25',
            'updated_time' => '16:00:00',
            'prior_reminder_sent_at' => $sentAt->toIso8601String(),
            'reminder_mode' => ReminderMode::Relative->value,
        ]);

    Queue::assertNotPushed(SendAppointmentReminderJob::class);
});

it('re-arms a same-day time nudge when no reminder was sent yet', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $oldToken = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-25',
        'time' => '14:30:00',
        'reminder_job_id' => $oldToken,
        'reminder_sent_at' => null,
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
    expect($fresh->reminder_job_id)->not->toBeNull()
        ->and($fresh->reminder_job_id)->not->toBe($oldToken)
        ->and($fresh->reminder_sent_at)->toBeNull();

    Queue::assertPushed(SendAppointmentReminderJob::class);
    expect(AuditLog::query()->where('action', 'reminder.resend_suppressed_same_window')->count())->toBe(0);
});

it('suppresses a same-day time nudge after send even when patient identity also changes', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $newPatient = reminderPatient($therapist, '+96170222222');
    $oldToken = (string) Str::uuid();
    $sentAt = now()->subHours(2);
    $appointment = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-25',
        'time' => '14:30:00',
        'reminder_job_id' => $oldToken,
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

    $fresh = $appointment->fresh();
    expect($fresh->patient_id)->toBe($newPatient->id)
        ->and($fresh->reminder_job_id)->toBe($oldToken)
        ->and($fresh->reminder_sent_at?->equalTo($sentAt))->toBeTrue();

    Queue::assertNotPushed(SendAppointmentReminderJob::class);
    expect(AuditLog::query()->where('action', 'reminder.resend_suppressed_same_window')->count())->toBe(1);
});

it('re-arms at now plus 10 minutes when rescheduled inside the 24-hour window', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $appointment = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-25',
        'reminder_job_id' => (string) Str::uuid(),
        'reminder_sent_at' => now()->subDay(),
    ]);
    $expectedSendAt = now()->copy()->addMinutes(10);

    app(IAppointmentService::class)->update(new UpdateAppointmentData(
        appointmentId: $appointment->id,
        date: '2026-07-23',
        time: '09:00:00',
        duration: 45,
        type: AppointmentType::FollowUp,
        injuryId: null,
        notes: null,
        locationType: AppointmentLocationType::Clinic,
    ), $therapist->id);

    expect($appointment->fresh()->reminder_job_id)->not->toBeNull()
        ->and($appointment->fresh()->reminder_sent_at)->toBeNull();
    Queue::assertPushed(SendAppointmentReminderJob::class, fn (SendAppointmentReminderJob $job): bool => $job->delay?->format('Y-m-d H:i:s') === $expectedSendAt->format('Y-m-d H:i:s'));
});

it('preserves reminder state when an edit does not change date or time', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $token = (string) Str::uuid();
    $sentAt = now()->subDay();
    $appointment = reminderAppointment($therapist, $patient, [
        'reminder_job_id' => $token,
        'reminder_sent_at' => $sentAt,
    ]);

    app(IAppointmentService::class)->update(new UpdateAppointmentData(
        appointmentId: $appointment->id,
        date: '2026-08-01',
        time: '14:30:00',
        duration: 90,
        type: AppointmentType::ReAssessment,
        injuryId: null,
        notes: 'Only non-start fields changed',
        locationType: AppointmentLocationType::Clinic,
    ), $therapist->id);

    $fresh = $appointment->fresh();
    expect($fresh->reminder_job_id)->toBe($token)
        ->and($fresh->reminder_sent_at?->equalTo($sentAt))->toBeTrue();
    Queue::assertNotPushed(SendAppointmentReminderJob::class);
});

it('invalidates pending reminder work on complete cancel no-show and delete', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $service = app(IAppointmentService::class);

    $completed = reminderAppointment($therapist, $patient, ['reminder_job_id' => (string) Str::uuid()]);
    $cancelled = reminderAppointment($therapist, $patient, ['reminder_job_id' => (string) Str::uuid()]);
    $missed = reminderAppointment($therapist, $patient, ['reminder_job_id' => (string) Str::uuid()]);
    $deleted = reminderAppointment($therapist, $patient, ['reminder_job_id' => (string) Str::uuid()]);

    $service->complete($completed->id, $therapist->id);
    $service->cancel($cancelled->id, $therapist->id);
    $service->markNoShow($missed->id, $therapist->id);
    $service->delete($deleted->id, $therapist->id);

    expect($completed->fresh()->reminder_job_id)->toBeNull()
        ->and($cancelled->fresh()->reminder_job_id)->toBeNull()
        ->and($missed->fresh()->reminder_job_id)->toBeNull()
        ->and(AppointmentSchedule::query()->find($deleted->id))->toBeNull();
});

it('re-arms an eligible restored appointment but not an already-sent unchanged slot', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $service = app(IAppointmentService::class);

    $unsent = reminderAppointment($therapist, $patient, [
        'status' => AppointmentStatus::Cancelled->value,
        'reminder_job_id' => null,
        'reminder_sent_at' => null,
    ]);
    $sent = reminderAppointment($therapist, $patient, [
        'status' => AppointmentStatus::Missed->value,
        'reminder_job_id' => null,
        'reminder_sent_at' => now()->subDay(),
    ]);

    $service->revertToScheduled($unsent->id, $therapist->id);
    $service->revertToScheduled($sent->id, $therapist->id);

    expect($unsent->fresh()->reminder_job_id)->not->toBeNull()
        ->and($sent->fresh()->reminder_job_id)->toBeNull();
    Queue::assertPushed(SendAppointmentReminderJob::class, 1);
});

it('resolves the guardian from this exact patient relationship', function (): void {
    [$therapistA] = reminderTherapist('Maya', 'Haddad');
    [$therapistB] = reminderTherapist('Karim', 'Nassar');
    $childUser = User::factory()->patient()->create(['phone' => null]);
    $relationshipA = Patient::factory()->create(['user_id' => $childUser->id, 'therapist_id' => $therapistA->id]);
    $relationshipB = Patient::factory()->create(['user_id' => $childUser->id, 'therapist_id' => $therapistB->id]);
    $guardianA = User::factory()->patient()->create([
        'first_name' => 'Nadine',
        'middle_name' => null,
        'last_name' => 'Saleh',
        'phone' => '+96171111111',
    ]);
    $guardianB = User::factory()->patient()->create([
        'first_name' => 'Other',
        'middle_name' => null,
        'last_name' => 'Guardian',
        'phone' => '+96172222222',
    ]);
    GuardianPatient::query()->create([
        'guardian_user_id' => $guardianA->id,
        'patient_id' => $relationshipA->id,
        'relationship' => 'mother',
    ]);
    GuardianPatient::query()->create([
        'guardian_user_id' => $guardianB->id,
        'patient_id' => $relationshipB->id,
        'relationship' => 'father',
    ]);
    $appointment = reminderAppointment($therapistA, $relationshipA);

    $recipient = app(IAppointmentReminderRecipientResolver::class)->resolve($appointment);

    expect($recipient?->phone)->toBe('+96171111111')
        ->and($recipient?->recipientName)->toBe('Nadine Saleh')
        ->and($recipient?->recipientKind)->toBe('guardian')
        ->and($recipient?->recipientUserId)->toBe($guardianA->id);
});

it('sends approved variables and marks success so replay cannot duplicate delivery', function (): void {
    [$therapist] = reminderTherapist('Maya', 'Haddad');
    $therapist->forceFill(['phone' => '+96170999999'])->save();
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'time' => '14:30:00',
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Clinic->value,
    ]);
    $service = app(IAppointmentReminderService::class);

    $service->send($appointment->id, $jobId, 1);
    $service->send($appointment->id, $jobId, 2);

    expect($this->channel->messages)->toHaveCount(1);
    $message = $this->channel->messages[0];
    expect($message->to)->toBe('+96170111111')
        ->and($message->contentSid)->toBe('HXfea8bae2f376b88e6c789c5d7b207e7a')
        ->and($message->variables)->toBe([
            '1' => 'Rana Saleh',
            '2' => 'Aug 1, 2026',
            '3' => '2:30 PM',
            '4' => 'Maya Haddad',
            '5' => 'Clinic location',
            '6' => '+961 70 999 999',
        ])
        ->and($appointment->fresh()->reminder_job_id)->toBeNull()
        ->and($appointment->fresh()->reminder_sent_at)->not->toBeNull();

    $sent = AuditLog::query()->where('action', 'reminder.sent')->first();
    expect($sent)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'reminder.sent')->count())->toBe(1)
        ->and($sent->new_values['template'] ?? null)->toBe('theralink_appointment_reminder')
        ->and($sent->new_values['content_sid'] ?? null)->toBe('HXfea8bae2f376b88e6c789c5d7b207e7a')
        ->and($sent->new_values['location_type'] ?? null)->toBe('clinic')
        ->and($sent->new_values['content_variable_2'] ?? null)->toBe('Aug 1, 2026')
        ->and($sent->new_values['appointment_start'] ?? null)->toBe('2026-08-01T14:30:00+03:00')
        ->and($sent->new_values['content_variables']['2'] ?? null)->toBe('Aug 1, 2026')
        ->and($sent->new_values['content_variables']['3'] ?? null)->toBe('2:30 PM')
        ->and($sent->new_values['content_variables']['1'] ?? null)->toBe(LogRedactor::maskContact('Rana Saleh'))
        ->and($sent->new_values['content_variables']['6'] ?? null)->toBe(LogRedactor::maskPhone('+96170999999'));
});

it('claims reminder state before channel delivery and marks sent only after success', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, ['reminder_job_id' => $jobId]);

    app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    $fresh = $appointment->fresh();

    expect($fresh->reminder_sent_at)->not->toBeNull()
        ->and($fresh->reminder_job_id)->toBeNull()
        ->and($this->channel->messages)->toHaveCount(1);
});

it('audits mark failure after delivery, throws, and does not resend on queue retry', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, ['reminder_job_id' => $jobId]);

    $this->app->instance(
        IAppointmentReminderRepository::class,
        reminderRepositoryWithMarkSentResults([false, false, false]),
    );

    try {
        app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);
        expect(false)->toBeTrue('Expected MessageDeliveryException after mark failures');
    } catch (MessageDeliveryException $exception) {
        expect($exception->getMessage())->toContain('could not be persisted');
    }

    $claimToken = (string) $appointment->fresh()->reminder_job_id;

    expect($this->channel->messages)->toHaveCount(1)
        ->and($claimToken)->not->toBe($jobId)
        ->and($appointment->fresh()->reminder_sent_at)->toBeNull();

    $failedAudit = AuditLog::query()
        ->where('action', ReconcileStuckReminderClaimsService::ACTION_MARK_FAILED_AFTER_DELIVERY)
        ->where('entity_id', $appointment->id)
        ->sole();

    expect($failedAudit->new_values['claim_token'] ?? null)->toBe($claimToken)
        ->and($failedAudit->new_values['mark_attempts'] ?? null)->toBe(3)
        ->and($failedAudit->new_values['armed_job_id'] ?? null)->toBe($jobId);

    $this->app->forgetInstance(IAppointmentReminderRepository::class);
    $this->app->forgetInstance(IAppointmentReminderService::class);

    app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 2);

    expect($this->channel->messages)->toHaveCount(1);
});

it('records redacted reminder content variables on send', function (): void {
    [$therapist] = reminderTherapist('Maya', 'Haddad');
    $therapist->forceFill(['phone' => '+96170999999'])->save();
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'time' => '16:00:00',
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Private->value,
    ]);

    app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    $sent = AuditLog::query()->where('action', 'reminder.sent')->sole();

    expect($sent->new_values['content_variable_2'] ?? null)->toBe('Aug 1, 2026')
        ->and($sent->new_values['appointment_start'] ?? null)->toBe('2026-08-01T16:00:00+03:00')
        ->and($sent->new_values['content_variables']['2'] ?? null)->toBe('Aug 1, 2026')
        ->and($sent->new_values['content_variables']['3'] ?? null)->toBe('4:00 PM')
        ->and($sent->new_values['content_variables']['5'] ?? null)->toBe(LogRedactor::maskPhone('+96170999999'));
});

it('writes appointment.datetime.changed when an appointment is rescheduled', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $appointment = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-25',
        'time' => '14:30:00',
    ]);

    app(IAppointmentService::class)->update(new UpdateAppointmentData(
        appointmentId: $appointment->id,
        date: '2026-07-26',
        time: '16:00:00',
        duration: 45,
        type: AppointmentType::FollowUp,
        injuryId: null,
        notes: 'Moved',
        locationType: AppointmentLocationType::Clinic,
    ), $therapist->id);

    $audit = AuditLog::query()->where('action', 'appointment.datetime.changed')->sole();

    expect($audit->entity_id)->toBe($appointment->id)
        ->and($audit->old_values)->toBe(['date' => '2026-07-25', 'time' => '14:30:00'])
        ->and($audit->new_values)->toBe(['date' => '2026-07-26', 'time' => '16:00:00']);
});

it('formats appointment date as M j Y without zero-padded day in clinic reminder variable two', function (): void {
    [$therapist] = reminderTherapist('Maya', 'Haddad');
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'date' => '2026-09-02',
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Clinic->value,
    ]);

    app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    expect($this->channel->messages[0]->variables['2'])->toBe('Sep 2, 2026')
        ->and($this->channel->messages[0]->variables['2'])->not->toBe('Sep 02, 2026')
        ->and($this->channel->messages[0]->variables['3'])->toBe('2:30 PM');
});

it('formats appointment date as M j Y without zero-padded day in private reminder variable two', function (): void {
    [$therapist] = reminderTherapist('Maya', 'Haddad');
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'date' => '2026-09-02',
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Private->value,
    ]);

    app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    expect($this->channel->messages[0]->variables['2'])->toBe('Sep 2, 2026')
        ->and($this->channel->messages[0]->variables['2'])->not->toBe('Sep 02, 2026')
        ->and($this->channel->messages[0]->variables['3'])->toBe('2:30 PM');
});

it('falls back reminder variable two when appointment date is missing', function (): void {
    [$therapist] = reminderTherapist('Maya', 'Haddad');
    $patient = reminderPatient($therapist);
    $appointment = reminderAppointment($therapist, $patient, [
        'location_type' => AppointmentLocationType::Private->value,
    ]);
    $appointment->date = null;

    $service = app(IAppointmentReminderService::class);
    $method = new ReflectionMethod($service, 'buildReminderVariables');
    $method->setAccessible(true);

    $variables = $method->invoke($service, $appointment, 'Rana Saleh');

    expect($variables['2'])->toBe('soon');
});

it('uses account full name for reminder variable four when no reminder display name override is saved', function (): void {
    [$therapist] = reminderTherapist('Maya', 'Haddad');
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Private->value,
    ]);

    app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    expect($this->channel->messages[0]->variables['4'])->toBe('Maya Haddad');
});

it('uses reminder_display_name override for reminder variable four when set', function (): void {
    [$therapist, $profile] = reminderTherapist('Maya', 'Haddad');
    $profile->forceFill(['reminder_display_name' => 'Dr. Maya'])->save();
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Private->value,
    ]);

    app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    expect($this->channel->messages[0]->variables['4'])->toBe('Dr. Maya');
});

it('reverts reminder display name override to null on empty save and falls back to account name on send', function (): void {
    [$therapist, $profile] = reminderTherapist('Maya', 'Haddad');
    $profile->forceFill(['reminder_display_name' => 'Dr. Maya'])->save();

    app(\App\Domains\Therapists\Actions\UpdateTherapistReminderDisplayNameAction::class)->execute(
        new \App\Domains\Therapists\DTO\UpdateTherapistReminderDisplayNameData(
            therapistUserId: (int) $therapist->id,
            reminderDisplayName: '   ',
        ),
    );

    expect($profile->fresh()->reminder_display_name)->toBeNull();

    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Private->value,
    ]);

    app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    expect($this->channel->messages[0]->variables['4'])->toBe('Maya Haddad');
});

it('uses default therapist location fallbacks for clinic reminders when appointment has no linked location', function (): void {
    [$therapist, $profile] = reminderTherapist('Maya', 'Haddad');
    $profile->locations()->create([
        'name' => 'Downtown Clinic',
        'address' => '123 Hamra Street, Beirut',
        'phone' => '+96170123456',
        'is_default' => true,
    ]);
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'time' => '14:30:00',
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Clinic->value,
        'therapist_location_id' => null,
    ]);

    app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    $variables = $this->channel->messages[0]->variables;

    expect($variables)->toHaveKeys(['1', '2', '3', '4', '5', '6'])
        ->and($variables['2'])->toBe('Aug 1, 2026')
        ->and($variables['5'])->toBe('123 Hamra Street, Beirut')
        ->and($variables['6'])->toBe('+961 70 123 456')
        ->and($variables['5'])->not->toBe('')
        ->and($variables['6'])->not->toBe('');
});

it('uses linked therapist location address and phone for clinic reminder variables', function (): void {
    [$therapist, $profile] = reminderTherapist('Maya', 'Haddad');
    $location = $profile->locations()->create([
        'name' => 'Branch B',
        'address' => '456 Verdun Ave',
        'phone' => '+96170888888',
        'is_default' => false,
    ]);
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'time' => '14:30:00',
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Clinic->value,
        'therapist_location_id' => $location->id,
    ]);

    app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    $variables = $this->channel->messages[0]->variables;

    expect($variables['5'])->toBe('456 Verdun Ave')
        ->and($variables['6'])->toBe('+961 70 888 888');
});

it('uses the assigned clinic location in reminder variables after that location is soft-deleted', function (): void {
    [$therapist, $profile] = reminderTherapist('Maya', 'Haddad');
    $profile->locations()->create([
        'name' => 'Downtown Clinic',
        'address' => '123 Hamra Street, Beirut',
        'phone' => '+96170123456',
        'is_default' => true,
    ]);
    $assigned = $profile->locations()->create([
        'name' => 'Branch B',
        'address' => '456 Verdun Ave',
        'phone' => '+96170888888',
        'is_default' => false,
    ]);
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'time' => '14:30:00',
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Clinic->value,
        'therapist_location_id' => $assigned->id,
    ]);
    $assigned->delete();

    app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    $variables = $this->channel->messages[0]->variables;

    expect($variables['5'])->toBe('456 Verdun Ave')
        ->and($variables['6'])->toBe('+961 70 888 888')
        ->and($variables['5'])->not->toBe('123 Hamra Street, Beirut')
        ->and($variables['6'])->not->toBe('+961 70 123 456');
});

it('appends maps_url onto clinic reminder variable five when the location has a maps link', function (): void {
    [$therapist, $profile] = reminderTherapist('Maya', 'Haddad');
    $location = $profile->locations()->create([
        'name' => 'Branch B',
        'address' => '456 Verdun Ave',
        'phone' => '+96170888888',
        'maps_url' => 'https://maps.google.com/?q=456+Verdun+Ave',
        'is_default' => false,
    ]);
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'time' => '14:30:00',
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Clinic->value,
        'therapist_location_id' => $location->id,
    ]);

    app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    $variables = $this->channel->messages[0]->variables;

    expect($variables['5'])->toBe('456 Verdun Ave — https://maps.google.com/?q=456+Verdun+Ave')
        ->and($variables['5'])->not->toContain("\n")
        ->and($variables['5'])->not->toContain("\r")
        ->and($variables['5'])->not->toContain("\t")
        ->and($variables['6'])->toBe('+961 70 888 888')
        ->and($variables)->toHaveKeys(['1', '2', '3', '4', '5', '6']);
});

it('sanitizes a multiline clinic address into a single-line content variable five', function (): void {
    [$therapist, $profile] = reminderTherapist('Maya', 'Haddad');
    $location = $profile->locations()->create([
        'name' => 'Ashrafieh',
        'address' => "Alfred Naache Street\nHashem Building\n6th floor",
        'phone' => '+96170123456',
        'maps_url' => null,
        'is_default' => true,
    ]);
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'time' => '14:30:00',
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Clinic->value,
        'therapist_location_id' => $location->id,
    ]);

    app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    $variables = $this->channel->messages[0]->variables;

    expect($variables['5'])->toBe('Alfred Naache Street Hashem Building 6th floor')
        ->and($variables['5'])->not->toContain("\n")
        ->and($variables['5'])->not->toContain("\r")
        ->and($variables['5'])->not->toContain("\t")
        ->and($variables)->toHaveKeys(['1', '2', '3', '4', '5', '6']);

    foreach ($variables as $value) {
        expect($value)
            ->not->toContain("\n")
            ->not->toContain("\r")
            ->not->toContain("\t")
            ->and($value)->not->toMatch('/ {5,}/');
    }
});

it('strips carriage returns and tabs from clinic location address in content variables', function (): void {
    [$therapist, $profile] = reminderTherapist('Maya', 'Haddad');
    $location = $profile->locations()->create([
        'name' => 'Ashrafieh',
        'address' => "Alfred Naache Street\rHashem Building\t6th floor",
        'phone' => '+96170123456',
        'maps_url' => null,
        'is_default' => true,
    ]);
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'time' => '14:30:00',
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Clinic->value,
        'therapist_location_id' => $location->id,
    ]);

    app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    expect($this->channel->messages[0]->variables['5'])
        ->toBe('Alfred Naache Street Hashem Building 6th floor')
        ->not->toContain("\r")
        ->not->toContain("\t");
});

it('leaves clinic reminder variable five unchanged when maps_url is null', function (): void {
    [$therapist, $profile] = reminderTherapist('Maya', 'Haddad');
    $profile->locations()->create([
        'name' => 'Downtown Clinic',
        'address' => '123 Hamra Street, Beirut',
        'phone' => '+96170123456',
        'maps_url' => null,
        'is_default' => true,
    ]);
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'time' => '14:30:00',
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Clinic->value,
        'therapist_location_id' => null,
    ]);

    app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    expect($this->channel->messages[0]->variables['5'])->toBe('123 Hamra Street, Beirut');
});

it('never sends a truncated variable payload for clinic appointment reminders', function (): void {
    [$therapist] = reminderTherapist();
    $therapist->forceFill(['phone' => null])->save();
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Clinic->value,
        'therapist_location_id' => null,
    ]);

    app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    $variables = $this->channel->messages[0]->variables;

    expect(array_keys($variables))->toHaveCount(6)
        ->and($variables)->toHaveKeys(['1', '2', '3', '4', '5', '6'])
        ->and($variables)->not->toHaveCount(3)
        ->and($variables['2'])->toBe('Aug 1, 2026')
        ->and($variables['5'])->toBe('Clinic location')
        ->and($variables['6'])->toBe('Contact your clinic')
        ->and(collect($variables)->every(static fn (string $value): bool => trim($value) !== ''))->toBeTrue();
});

it('sends the private template SID when location_type is private', function (): void {
    [$therapist] = reminderTherapist('Maya', 'Haddad');
    $therapist->forceFill(['phone' => null])->save();
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'time' => '14:30:00',
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Private->value,
    ]);

    app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    expect($this->channel->messages)->toHaveCount(1)
        ->and($this->channel->messages[0]->contentSid)->toBe('HX9d4f143b8247ede750a24492396b45ab')
        ->and($this->channel->messages[0]->variables)->toBe([
            '1' => 'Rana Saleh',
            '2' => 'Aug 1, 2026',
            '3' => '2:30 PM',
            '4' => 'Maya Haddad',
            '5' => 'Contact your clinic',
        ]);

    $sent = AuditLog::query()->where('action', 'reminder.sent')->first();
    expect($sent)->not->toBeNull()
        ->and($sent->new_values['template'] ?? null)->toBe('theralink_appointment_reminder_private')
        ->and($sent->new_values['content_sid'] ?? null)->toBe('HX9d4f143b8247ede750a24492396b45ab')
        ->and($sent->new_values['location_type'] ?? null)->toBe('private');
});

it('sends therapist phone as private reminder variable five', function (): void {
    [$therapist] = reminderTherapist('Maya', 'Haddad');
    $therapist->forceFill(['phone' => '+96170999999'])->save();
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'time' => '14:30:00',
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Private->value,
    ]);

    app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    expect($this->channel->messages[0]->variables)->toBe([
        '1' => 'Rana Saleh',
        '2' => 'Aug 1, 2026',
        '3' => '2:30 PM',
        '4' => 'Maya Haddad',
        '5' => '+961 70 999 999',
    ]);
});

it('strips tabs and newlines from reminder content variables', function (): void {
    [$therapist, $profile] = reminderTherapist('Maya', 'Haddad');
    $profile->forceFill(['reminder_display_name' => "Dr.\tMaya\nHaddad"])->save();
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Private->value,
    ]);

    app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    $variables = $this->channel->messages[0]->variables;

    expect($variables['4'])->toBe('Dr. Maya Haddad')
        ->and($variables['4'])->not->toContain("\t")
        ->and($variables['4'])->not->toContain("\n")
        ->and(array_keys($variables))->toHaveCount(5);
});

it('skips without retry when no direct or relationship guardian contact exists', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist, null);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, ['reminder_job_id' => $jobId]);

    app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    expect($this->channel->attempts)->toBe(0)
        ->and($appointment->fresh()->reminder_job_id)->toBeNull();
    expect(AuditLog::query()->where('action', 'reminder.skipped_no_contact')->count())->toBe(1);
});

it('skips reminder delivery when whatsapp reminders are disabled without marking sent', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, ['reminder_job_id' => $jobId]);

    app(IAdminSettingService::class)->getOrCreate()->forceFill([
        'whatsapp_reminders_enabled' => false,
    ])->save();

    expect(fn () => app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1))
        ->not->toThrow(Throwable::class);

    $appointment->refresh();

    expect($this->channel->attempts)->toBe(0)
        ->and($this->channel->messages)->toBeEmpty()
        ->and($appointment->reminder_job_id)->toBe($jobId)
        ->and($appointment->reminder_sent_at)->toBeNull()
        ->and(AuditLog::query()->where('action', 'reminder.sent')->count())->toBe(0);

    $skipped = AuditLog::query()->where('action', 'reminder.skipped_whatsapp_reminders_disabled')->sole();

    expect($skipped->new_values)->toMatchArray([
        'appointment_id' => $appointment->id,
        'job_id' => $jobId,
    ]);
});

it('releases at 60 and 300 seconds then logs audits and fails on attempt three', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Clinic->value,
    ]);
    $this->channel->failuresRemaining = 3;
    Log::spy();

    $job = (new SendAppointmentReminderJob($appointment->id, $jobId))->withFakeQueueInteractions();

    $job->job->attempts = 1;
    $job->handle(app(\App\Domains\Appointments\Actions\SendAppointmentReminderAction::class), app(\App\Domains\Appointments\Actions\RecordAppointmentReminderFinalFailureAction::class));
    expect($job->job->releaseDelay)->toBe(60);

    $job->job->attempts = 2;
    $job->handle(app(\App\Domains\Appointments\Actions\SendAppointmentReminderAction::class), app(\App\Domains\Appointments\Actions\RecordAppointmentReminderFinalFailureAction::class));
    expect($job->job->releaseDelay)->toBe(300);

    $job->job->attempts = 3;
    expect(fn () => $job->handle(
        app(\App\Domains\Appointments\Actions\SendAppointmentReminderAction::class),
        app(\App\Domains\Appointments\Actions\RecordAppointmentReminderFinalFailureAction::class),
    ))->not->toThrow(Throwable::class);

    $job->assertFailedWith(MessageDeliveryException::class);
    expect($job->tries)->toBe(3)
        ->and($job->timeout)->toBe(30)
        ->and($job->backoff())->toBe([60, 300])
        ->and($this->channel->attempts)->toBe(3)
        ->and(AuditLog::query()->where('action', 'reminder.failed_final')->count())->toBe(1);

    $failed = AuditLog::query()->where('action', 'reminder.failed_final')->first();
    expect($failed)->not->toBeNull()
        ->and($failed->new_values['location_type'] ?? null)->toBe('clinic')
        ->and($failed->new_values['template'] ?? null)->toBe('theralink_appointment_reminder')
        ->and($failed->new_values['content_sid'] ?? null)->toBe('HXfea8bae2f376b88e6c789c5d7b207e7a')
        ->and($failed->new_values['failure_reason'] ?? null)->toBe('provider_rejected')
        ->and($failed->new_values['channel'] ?? null)->toBe('whatsapp');

    Log::shouldHaveReceived('log')
        ->with('error', 'Appointment reminder delivery failed permanently.', Mockery::type('array'))
        ->once();
});

it('records enriched failed_final audit when private template SID is missing', function (): void {
    config(['services.twilio.whatsapp_appointment_reminder_private_template' => '']);

    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Private->value,
    ]);

    $job = (new SendAppointmentReminderJob($appointment->id, $jobId))->withFakeQueueInteractions();

    $job->job->attempts = 1;
    $job->handle(app(\App\Domains\Appointments\Actions\SendAppointmentReminderAction::class), app(\App\Domains\Appointments\Actions\RecordAppointmentReminderFinalFailureAction::class));
    expect($job->job->releaseDelay)->toBe(60);

    $job->job->attempts = 2;
    $job->handle(app(\App\Domains\Appointments\Actions\SendAppointmentReminderAction::class), app(\App\Domains\Appointments\Actions\RecordAppointmentReminderFinalFailureAction::class));
    expect($job->job->releaseDelay)->toBe(300);

    $job->job->attempts = 3;
    $job->handle(app(\App\Domains\Appointments\Actions\SendAppointmentReminderAction::class), app(\App\Domains\Appointments\Actions\RecordAppointmentReminderFinalFailureAction::class));

    $job->assertFailedWith(MessageDeliveryException::class);
    expect($this->channel->attempts)->toBe(0)
        ->and(AuditLog::query()->where('action', 'reminder.failed_final')->count())->toBe(1);

    $failed = AuditLog::query()->where('action', 'reminder.failed_final')->first();
    expect($failed)->not->toBeNull()
        ->and($failed->new_values['location_type'] ?? null)->toBe('private')
        ->and($failed->new_values['template'] ?? null)->toBe('theralink_appointment_reminder_private')
        ->and($failed->new_values['content_sid'] ?? null)->toBeNull()
        ->and($failed->new_values['failure_reason'] ?? null)->toBe('template_sid_not_configured')
        ->and($failed->new_values['channel'] ?? null)->toBe('whatsapp');
});

it('can succeed after a transient released attempt without a final failure audit', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, ['reminder_job_id' => $jobId]);
    $this->channel->failuresRemaining = 1;
    $job = (new SendAppointmentReminderJob($appointment->id, $jobId))->withFakeQueueInteractions();

    $job->job->attempts = 1;
    $job->handle(app(\App\Domains\Appointments\Actions\SendAppointmentReminderAction::class), app(\App\Domains\Appointments\Actions\RecordAppointmentReminderFinalFailureAction::class));
    expect($job->job->releaseDelay)->toBe(60);

    $job->job->attempts = 2;
    $job->handle(app(\App\Domains\Appointments\Actions\SendAppointmentReminderAction::class), app(\App\Domains\Appointments\Actions\RecordAppointmentReminderFinalFailureAction::class));

    expect($this->channel->attempts)->toBe(2)
        ->and($this->channel->messages)->toHaveCount(1)
        ->and($appointment->fresh()->reminder_sent_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'reminder.failed_final')->count())->toBe(0);
});

it('keeps relative-mode arming at start minus 24 hours even when reminder_time is stored', function (): void {
    [$therapist, $profile] = reminderTherapist();
    $profile->forceFill([
        'reminder_mode' => ReminderMode::Relative,
        'reminder_time' => '20:00:00',
    ])->save();
    $patient = reminderPatient($therapist);

    $appointment = app(IAppointmentService::class)->create(
        reminderCreateData($therapist, $patient, '2026-07-24', '14:30:00'),
    );

    expect($appointment->reminder_job_id)->not->toBeNull();

    Queue::assertPushed(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use ($appointment): bool {
        return $job->appointmentId === $appointment->id
            && $job->delay?->format('Y-m-d H:i:s') === '2026-07-23 14:30:00';
    });
});

it('does not arm a delayed job for a future-dated fixed-time appointment', function (): void {
    [$therapist, $profile] = reminderTherapist();
    $profile->forceFill([
        'reminder_mode' => ReminderMode::FixedTime,
        'reminder_time' => '20:00:00',
    ])->save();
    $patient = reminderPatient($therapist);

    $appointment = app(IAppointmentService::class)->create(
        reminderCreateData($therapist, $patient, '2026-07-24', '14:30:00'),
    );

    expect($appointment->reminder_job_id)->toBeNull()
        ->and($appointment->reminder_sent_at)->toBeNull();

    Queue::assertNotPushed(SendAppointmentReminderJob::class);
    expect(AuditLog::query()->where('action', 'reminder.armed')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'reminder.armed_immediate_fixed_time_fallback')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'reminder.skipped_less_than_24h')->count())->toBe(0);
});

it('skips fixed-time arming when reminder_time is missing', function (): void {
    [$therapist, $profile] = reminderTherapist();
    $profile->forceFill([
        'reminder_mode' => ReminderMode::FixedTime,
        'reminder_time' => null,
    ])->save();
    $patient = reminderPatient($therapist);

    $appointment = app(IAppointmentService::class)->create(
        reminderCreateData($therapist, $patient, '2026-07-24', '14:30:00'),
    );

    expect($appointment->reminder_job_id)->toBeNull();
    Queue::assertNotPushed(SendAppointmentReminderJob::class);
    expect(AuditLog::query()->where('action', 'reminder.skipped_fixed_time_missing')->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'reminder.skipped_less_than_24h')->count())->toBe(0);
});

it('arms an immediate fixed-time fallback for a same-day future slot after the cutoff', function (): void {
    [$therapist, $profile] = reminderTherapist();
    $profile->forceFill([
        'reminder_mode' => ReminderMode::FixedTime,
        'reminder_time' => '09:00:00',
    ])->save();
    $patient = reminderPatient($therapist);
    $expectedSendAt = now()->copy()->addMinutes(10);

    $appointment = app(IAppointmentService::class)->create(
        reminderCreateData($therapist, $patient, '2026-07-22', '15:00:00'),
    );

    expect($appointment->reminder_job_id)->not->toBeNull()
        ->and($appointment->reminder_sent_at)->toBeNull();

    Queue::assertPushed(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use ($appointment, $expectedSendAt): bool {
        return $job->appointmentId === $appointment->id
            && $job->jobId === $appointment->reminder_job_id
            && $job->afterCommit === true
            && $job->delay?->format('Y-m-d H:i:s') === $expectedSendAt->format('Y-m-d H:i:s');
    });

    $fallback = AuditLog::query()->where('action', 'reminder.armed_immediate_fixed_time_fallback')->sole();
    expect($fallback->new_values['appointment_id'] ?? null)->toBe($appointment->id)
        ->and($fallback->new_values['trigger'] ?? null)->toBe('create')
        ->and($fallback->new_values['remind_at'] ?? null)->toBe($expectedSendAt->toIso8601String())
        ->and($fallback->new_values['appointment_start'] ?? null)->toBe('2026-07-22T15:00:00+03:00')
        ->and(AuditLog::query()->where('action', 'reminder.skipped_fixed_time_passed')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'reminder.skipped_fixed_time_too_soon')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'reminder.armed')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'reminder.skipped_less_than_24h')->count())->toBe(0);
});

it('skips fixed-time arming when the appointment start itself has already passed', function (): void {
    [$therapist, $profile] = reminderTherapist();
    $profile->forceFill([
        'reminder_mode' => ReminderMode::FixedTime,
        'reminder_time' => '09:00:00',
    ])->save();
    $patient = reminderPatient($therapist);
    $appointment = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-22',
        'time' => '09:00:00',
        'status' => AppointmentStatus::Scheduled->value,
        'reminder_job_id' => (string) Str::uuid(),
        'reminder_sent_at' => null,
    ]);

    app(IAppointmentReminderService::class)->arm($appointment, 'create', $therapist->id);

    expect($appointment->fresh()->reminder_job_id)->toBeNull();
    Queue::assertNotPushed(SendAppointmentReminderJob::class);

    $skipped = AuditLog::query()->where('action', 'reminder.skipped_fixed_time_passed')->sole();
    expect($skipped->new_values['appointment_id'] ?? null)->toBe($appointment->id)
        ->and($skipped->new_values['trigger'] ?? null)->toBe('create')
        ->and($skipped->new_values['appointment_start'] ?? null)->toBe('2026-07-22T09:00:00+03:00')
        ->and(AuditLog::query()->where('action', 'reminder.armed_immediate_fixed_time_fallback')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'reminder.skipped_fixed_time_too_soon')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'reminder.armed')->count())->toBe(0);
});

it('does not arm a next-day fixed-time booking after today cutoff because the batch owns that day', function (): void {
    Carbon::setTestNow(Carbon::create(2026, 7, 22, 16, 0, 0, 'Asia/Beirut'));

    [$therapist, $profile] = reminderTherapist();
    $profile->forceFill([
        'reminder_mode' => ReminderMode::FixedTime,
        'reminder_time' => '10:45:00',
    ])->save();
    $patient = reminderPatient($therapist);

    $appointment = app(IAppointmentService::class)->create(
        reminderCreateData($therapist, $patient, '2026-07-23', '18:30:00'),
    );

    expect($appointment->reminder_job_id)->toBeNull();
    Queue::assertNotPushed(SendAppointmentReminderJob::class);
    expect(AuditLog::query()->where('action', 'reminder.armed_immediate_fixed_time_fallback')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'reminder.armed')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'reminder.skipped_fixed_time_passed')->count())->toBe(0);
});

it('re-arms with the immediate fixed-time fallback when a reschedule lands after the cutoff', function (): void {
    [$therapist, $profile] = reminderTherapist();
    $profile->forceFill([
        'reminder_mode' => ReminderMode::FixedTime,
        'reminder_time' => '09:00:00',
    ])->save();
    $patient = reminderPatient($therapist);
    $expectedSendAt = now()->copy()->addMinutes(10);

    $appointment = app(IAppointmentService::class)->create(
        reminderCreateData($therapist, $patient, '2026-07-24', '14:30:00'),
    );

    expect($appointment->reminder_job_id)->toBeNull();
    expect(AuditLog::query()->where('action', 'reminder.armed')->count())->toBe(0);

    app(IAppointmentService::class)->update(new UpdateAppointmentData(
        appointmentId: $appointment->id,
        date: '2026-07-22',
        time: '15:00:00',
        duration: 45,
        type: AppointmentType::FollowUp,
        injuryId: null,
        notes: 'Moved into today after cutoff',
        locationType: AppointmentLocationType::Clinic,
    ), $therapist->id);

    $fresh = $appointment->fresh();
    expect($fresh->reminder_job_id)->not->toBeNull()
        ->and($fresh->reminder_sent_at)->toBeNull();

    Queue::assertPushed(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use ($fresh, $expectedSendAt): bool {
        return $job->appointmentId === $fresh->id
            && $job->jobId === $fresh->reminder_job_id
            && $job->afterCommit === true
            && $job->delay?->format('Y-m-d H:i:s') === $expectedSendAt->format('Y-m-d H:i:s');
    });

    $fallback = AuditLog::query()->where('action', 'reminder.armed_immediate_fixed_time_fallback')->sole();
    expect($fallback->new_values['appointment_id'] ?? null)->toBe($appointment->id)
        ->and($fallback->new_values['trigger'] ?? null)->toBe('reschedule')
        ->and($fallback->new_values['remind_at'] ?? null)->toBe($expectedSendAt->toIso8601String())
        ->and($fallback->new_values['appointment_start'] ?? null)->toBe('2026-07-22T15:00:00+03:00');
});

it('arms fixed-time catch-up at now plus 10 minutes when start is within the batch window but not under 10 minutes away', function (): void {
    [$therapist, $profile] = reminderTherapist();
    $profile->forceFill([
        'reminder_mode' => ReminderMode::FixedTime,
        'reminder_time' => '09:00:00',
    ])->save();
    $patient = reminderPatient($therapist);
    $expectedSendAt = now()->copy()->addMinutes(10);

    $appointment = app(IAppointmentService::class)->create(
        reminderCreateData($therapist, $patient, '2026-07-22', '10:30:00'),
    );

    expect($appointment->reminder_job_id)->not->toBeNull();
    Queue::assertPushed(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use ($expectedSendAt): bool {
        return $job->delay?->format('Y-m-d H:i:s') === $expectedSendAt->format('Y-m-d H:i:s');
    });
    expect(AuditLog::query()->where('action', 'reminder.armed_immediate_fixed_time_fallback')->count())->toBe(1);
});

it('arms fixed-time catch-up through the shared resolver without a 60-minute lead floor', function (): void {
    [$therapist, $profile] = reminderTherapist();
    $profile->forceFill([
        'reminder_mode' => ReminderMode::FixedTime,
        'reminder_time' => '09:00:00',
    ])->save();
    $patient = reminderPatient($therapist);
    $expectedSendAt = now()->copy()->addMinutes(10);

    $appointment = app(IAppointmentService::class)->create(
        reminderCreateData($therapist, $patient, '2026-07-22', '11:05:00'),
    );

    expect($appointment->reminder_job_id)->not->toBeNull()
        ->and($appointment->reminder_sent_at)->toBeNull();

    Queue::assertPushed(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use ($appointment, $expectedSendAt): bool {
        return $job->appointmentId === $appointment->id
            && $job->jobId === $appointment->reminder_job_id
            && $job->afterCommit === true
            && $job->delay?->format('Y-m-d H:i:s') === $expectedSendAt->format('Y-m-d H:i:s');
    });

    $fallback = AuditLog::query()->where('action', 'reminder.armed_immediate_fixed_time_fallback')->sole();
    expect($fallback->new_values['appointment_id'] ?? null)->toBe($appointment->id)
        ->and($fallback->new_values['trigger'] ?? null)->toBe('create')
        ->and($fallback->new_values['remind_at'] ?? null)->toBe($expectedSendAt->toIso8601String())
        ->and($fallback->new_values['appointment_start'] ?? null)->toBe('2026-07-22T11:05:00+03:00')
        ->and(AuditLog::query()->where('action', 'reminder.skipped_fixed_time_passed')->count())->toBe(0);
});

it('does not apply the relative 24-hour skip to fixed-time and leaves future days for the batch', function (): void {
    Carbon::setTestNow(Carbon::create(2026, 7, 23, 12, 0, 0, 'Asia/Beirut'));

    [$therapist, $profile] = reminderTherapist();
    $profile->forceFill([
        'reminder_mode' => ReminderMode::FixedTime,
        'reminder_time' => '20:00:00',
    ])->save();
    $patient = reminderPatient($therapist);

    $appointment = app(IAppointmentService::class)->create(
        reminderCreateData($therapist, $patient, '2026-07-24', '09:00:00'),
    );

    expect($appointment->reminder_job_id)->toBeNull();
    Queue::assertNotPushed(SendAppointmentReminderJob::class);
    expect(AuditLog::query()->where('action', 'reminder.armed')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'reminder.armed_immediate_fixed_time_fallback')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'reminder.skipped_less_than_24h')->count())->toBe(0);
});

it('rejects settings save for fixed_time without a reminder time and never invokes the action', function (): void {
    [$therapist, $profile] = reminderTherapist();
    $this->actingAs($therapist);

    Livewire::test(Settings::class)
        ->set('formReminderMode', ReminderMode::FixedTime->value)
        ->set('formReminderTime', '')
        ->call('saveReminderSettings')
        ->assertHasErrors(['formReminderTime']);

    $fresh = $profile->fresh();
    expect($fresh->reminder_mode)->toBe(ReminderMode::Relative)
        ->and($fresh->reminder_time)->toBeNull()
        ->and(AuditLog::query()->where('action', 'therapist.reminder_timing_updated')->count())->toBe(0);
    Queue::assertNotPushed(SendAppointmentReminderJob::class);
});

it('rearms only this therapists future unsent non-walk-in scheduled appointments on timing save', function (): void {
    [$therapist, $profile] = reminderTherapist();
    [$otherTherapist] = reminderTherapist('Karim', 'Nassar');
    $patient = reminderPatient($therapist);
    $otherPatient = reminderPatient($otherTherapist, '+96170222222');

    $matchingToken = (string) Str::uuid();
    $matching = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-26',
        'time' => '14:30:00',
        'reminder_job_id' => $matchingToken,
        'reminder_sent_at' => null,
    ]);

    $todayToken = (string) Str::uuid();
    $todayAfterCutoff = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-22',
        'time' => '15:00:00',
        'reminder_job_id' => $todayToken,
        'reminder_sent_at' => null,
    ]);

    $sentToken = (string) Str::uuid();
    $sentAt = now()->subDay();
    $alreadySent = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-27',
        'time' => '14:30:00',
        'reminder_job_id' => $sentToken,
        'reminder_sent_at' => $sentAt,
    ]);

    $walkInToken = (string) Str::uuid();
    $walkIn = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-26',
        'time' => '16:00:00',
        'patient_id' => null,
        'guest_patient_name' => 'Walk In',
        'reminder_job_id' => $walkInToken,
        'reminder_sent_at' => null,
    ]);

    $pastToken = (string) Str::uuid();
    $past = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-21',
        'time' => '14:30:00',
        'reminder_job_id' => $pastToken,
        'reminder_sent_at' => null,
    ]);

    $otherToken = (string) Str::uuid();
    $other = reminderAppointment($otherTherapist, $otherPatient, [
        'date' => '2026-07-26',
        'time' => '14:30:00',
        'reminder_job_id' => $otherToken,
        'reminder_sent_at' => null,
    ]);

    app(UpdateTherapistReminderTimingAction::class)->execute(new UpdateTherapistReminderTimingData(
        therapistUserId: (int) $therapist->id,
        reminderMode: ReminderMode::FixedTime,
        reminderTime: '09:00',
    ));

    $matchingFresh = $matching->fresh();
    expect($matchingFresh->reminder_job_id)->toBeNull()
        ->and($matchingFresh->reminder_sent_at)->toBeNull();

    Queue::assertNotPushed(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use ($matching): bool {
        return $job->appointmentId === $matching->id;
    });

    $todayFresh = $todayAfterCutoff->fresh();
    expect($todayFresh->reminder_job_id)->not->toBeNull()
        ->and($todayFresh->reminder_job_id)->not->toBe($todayToken)
        ->and($todayFresh->reminder_sent_at)->toBeNull();

    Queue::assertPushed(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use ($todayFresh): bool {
        return $job->appointmentId === $todayFresh->id
            && $job->jobId === $todayFresh->reminder_job_id
            && $job->afterCommit === true;
    });

    expect(AuditLog::query()
        ->where('action', 'reminder.armed_immediate_fixed_time_fallback')
        ->where('new_values->trigger', 'settings_rearm')
        ->count())->toBe(1);

    $sentFresh = $alreadySent->fresh();
    expect($sentFresh->reminder_job_id)->toBe($sentToken)
        ->and($sentFresh->reminder_sent_at?->equalTo($sentAt))->toBeTrue();

    expect($walkIn->fresh()->reminder_job_id)->toBe($walkInToken)
        ->and($past->fresh()->reminder_job_id)->toBe($pastToken)
        ->and($other->fresh()->reminder_job_id)->toBe($otherToken)
        ->and($profile->fresh()->reminder_mode)->toBe(ReminderMode::FixedTime);

    expect(AuditLog::query()->where('action', 'reminder.armed')->where('new_values->trigger', 'settings_rearm')->count())->toBe(0);
});

it('re-evaluates the same unsent appointment through the resolver after switching relative fixed and back to relative', function (): void {
    [$therapist, $profile] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $token = (string) Str::uuid();

    $appointment = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-26',
        'time' => '14:30:00',
        'reminder_job_id' => $token,
        'reminder_sent_at' => null,
    ]);

    app(UpdateTherapistReminderTimingAction::class)->execute(new UpdateTherapistReminderTimingData(
        therapistUserId: (int) $therapist->id,
        reminderMode: ReminderMode::FixedTime,
        reminderTime: '09:00',
    ));

    expect($appointment->fresh()->reminder_job_id)->toBeNull();

    app(UpdateTherapistReminderTimingAction::class)->execute(new UpdateTherapistReminderTimingData(
        therapistUserId: (int) $therapist->id,
        reminderMode: ReminderMode::Relative,
        reminderTime: null,
    ));

    $fresh = $appointment->fresh();
    expect($fresh->reminder_job_id)->not->toBeNull()
        ->and($fresh->reminder_job_id)->not->toBe($token);

    assertSingleReminderJobDelayedAt('2026-07-25 14:30:00');
});

it('does not touch already-sent reminder columns when the therapist flips modes', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $token = (string) Str::uuid();
    $sentAt = now()->subHours(2);
    $appointment = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-26',
        'reminder_job_id' => $token,
        'reminder_sent_at' => $sentAt,
    ]);

    app(UpdateTherapistReminderTimingAction::class)->execute(new UpdateTherapistReminderTimingData(
        therapistUserId: (int) $therapist->id,
        reminderMode: ReminderMode::FixedTime,
        reminderTime: '18:30',
    ));

    $fresh = $appointment->fresh();
    expect($fresh->reminder_job_id)->toBe($token)
        ->and($fresh->reminder_sent_at?->equalTo($sentAt))->toBeTrue();
});

it('registers global appointment-reminders rate limiting on the send job', function (): void {
    $job = new SendAppointmentReminderJob(1, (string) Str::uuid());
    $middleware = $job->middleware();

    expect($middleware)->toHaveCount(1)
        ->and($middleware[0])->toBeInstanceOf(RateLimited::class);

    $limiterName = new \ReflectionProperty($middleware[0], 'limiterName');
    expect($limiterName->getValue($middleware[0]))->toBe('appointment-reminders');
});

it('does not mutate appointment reminder tokens when the timing migration is already applied', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);

    $token = (string) Str::uuid();
    $sentAt = now()->subDay();
    reminderAppointment($therapist, $patient, [
        'reminder_job_id' => $token,
        'reminder_sent_at' => $sentAt,
    ]);

    $profileCount = TherapistProfile::query()->count();
    $appointmentChecksum = AppointmentSchedule::query()
        ->orderBy('id')
        ->get(['id', 'reminder_job_id', 'reminder_sent_at'])
        ->map(fn (AppointmentSchedule $row): array => [
            'id' => (int) $row->id,
            'reminder_job_id' => $row->reminder_job_id,
            'reminder_sent_at' => $row->reminder_sent_at?->toIso8601String(),
        ])
        ->all();

    $exitCode = Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]);

    expect($exitCode)->toBe(0)
        ->and(TherapistProfile::query()->count())->toBe($profileCount)
        ->and(
            AppointmentSchedule::query()
                ->orderBy('id')
                ->get(['id', 'reminder_job_id', 'reminder_sent_at'])
                ->map(fn (AppointmentSchedule $row): array => [
                    'id' => (int) $row->id,
                    'reminder_job_id' => $row->reminder_job_id,
                    'reminder_sent_at' => $row->reminder_sent_at?->toIso8601String(),
                ])
                ->all()
        )->toBe($appointmentChecksum)
        ->and(DB::table('therapist_profiles')->whereNull('reminder_mode')->count())->toBe(0);
});
