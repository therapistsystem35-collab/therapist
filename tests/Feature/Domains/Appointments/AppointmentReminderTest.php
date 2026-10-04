<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Logging\LogRedactor;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentReminderRepository;
use App\Domains\Appointments\Services\AppointmentReminderRecipientResolver;
use App\Domains\Appointments\Services\AppointmentReminderService;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Appointments\Services\ReconcileStuckReminderClaimsService;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Therapists\Actions\UpdateTherapistReminderTimingAction;
use App\Domains\Therapists\DTO\UpdateTherapistReminderTimingData;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\PhysioSettingsRemindersTab;
use Carbon\Carbon;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;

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

it('arms a matching delayed reminder for a linked appointment more than 24 hours away', function (string $zone): void {
    reminderUseZone($zone);

    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);

    $appointment = app(AppointmentService::class)->create(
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
})->with('engine zones');

it('arms at now plus 10 minutes when created less than 24 hours away', function (string $zone): void {
    reminderUseZone($zone);

    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $expectedSendAt = reminderNow()->addMinutes(10);

    $appointment = app(AppointmentService::class)->create(
        reminderCreateData($therapist, $patient, '2026-07-23', '09:59:00'),
    );

    expect($appointment->reminder_job_id)->not->toBeNull();
    Queue::assertPushed(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use ($appointment, $expectedSendAt): bool {
        return $job->appointmentId === $appointment->id
            && $job->delay?->format('Y-m-d H:i:s') === $expectedSendAt->format('Y-m-d H:i:s');
    });
})->with('engine zones');

it('never arms or audits reminder work for a walk-in appointment', function (): void {
    [$therapist] = reminderTherapist();

    $appointment = app(AppointmentService::class)->create(
        reminderCreateData($therapist, null, '2026-07-25'),
    );

    expect($appointment->patient_id)->toBeNull()
        ->and($appointment->reminder_job_id)->toBeNull();
    Queue::assertNotPushed(SendAppointmentReminderJob::class);
    expect(AuditLog::query()->where('action', 'like', 'reminder.%')->count())->toBe(0);
});

it('invalidates the old token and re-arms after a date or time reschedule', function (string $zone): void {
    reminderUseZone($zone);

    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $oldToken = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-25',
        'reminder_job_id' => $oldToken,
        'reminder_sent_at' => now()->subDay(),
    ]);

    app(AppointmentService::class)->update(new UpdateAppointmentData(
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
})->with('engine zones');

it('suppresses a same-day time nudge after the reminder was sent', function (string $zone): void {
    reminderUseZone($zone);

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

    app(AppointmentService::class)->update(new UpdateAppointmentData(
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
})->with('engine zones');

it('re-arms a same-day time nudge when no reminder was sent yet', function (string $zone): void {
    reminderUseZone($zone);

    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $oldToken = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-25',
        'time' => '14:30:00',
        'reminder_job_id' => $oldToken,
        'reminder_sent_at' => null,
    ]);

    app(AppointmentService::class)->update(new UpdateAppointmentData(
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
})->with('engine zones');

it('invalidates pending reminder work on complete cancel no-show and delete', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $service = app(AppointmentService::class);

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

it('re-arms an eligible restored appointment but not an already-sent unchanged slot', function (string $zone): void {
    reminderUseZone($zone);

    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $service = app(AppointmentService::class);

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
})->with('engine zones');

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

    $recipient = app(AppointmentReminderRecipientResolver::class)->resolve($appointment);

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
    $service = app(AppointmentReminderService::class);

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

    app(AppointmentReminderService::class)->send($appointment->id, $jobId, 1);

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
        AppointmentReminderRepository::class,
        reminderRepositoryWithMarkSentResults([false, false, false]),
    );

    try {
        app(AppointmentReminderService::class)->send($appointment->id, $jobId, 1);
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

    $this->app->forgetInstance(AppointmentReminderRepository::class);
    $this->app->forgetInstance(AppointmentReminderService::class);

    app(AppointmentReminderService::class)->send($appointment->id, $jobId, 2);

    expect($this->channel->messages)->toHaveCount(1);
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

    app(AppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    expect($this->channel->messages[0]->variables['2'])->toBe('Sep 2, 2026')
        ->and($this->channel->messages[0]->variables['2'])->not->toBe('Sep 02, 2026')
        ->and($this->channel->messages[0]->variables['3'])->toBe('2:30 PM');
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

    app(AppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    expect($this->channel->messages[0]->variables['4'])->toBe('Dr. Maya');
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

    app(AppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    $variables = $this->channel->messages[0]->variables;

    expect($variables['5'])->toBe('456 Verdun Ave')
        ->and($variables['6'])->toBe('+961 70 888 888');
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

    app(AppointmentReminderService::class)->send($appointment->id, $jobId, 1);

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

    app(AppointmentReminderService::class)->send($appointment->id, $jobId, 1);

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

    app(AppointmentReminderService::class)->send($appointment->id, $jobId, 1);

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

it('skips without retry when no direct or relationship guardian contact exists', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist, null);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, ['reminder_job_id' => $jobId]);

    app(AppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    expect($this->channel->attempts)->toBe(0)
        ->and($appointment->fresh()->reminder_job_id)->toBeNull();
    expect(AuditLog::query()->where('action', 'reminder.skipped_no_contact')->count())->toBe(1);
});

it('skips reminder delivery when whatsapp reminders are disabled without marking sent', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, ['reminder_job_id' => $jobId]);

    app(AdminSettingService::class)->getOrCreate()->forceFill([
        'whatsapp_reminders_enabled' => false,
    ])->save();

    expect(fn () => app(AppointmentReminderService::class)->send($appointment->id, $jobId, 1))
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
    $job->handle(app(\App\Domains\Appointments\Services\AppointmentReminderService::class));
    expect($job->job->releaseDelay)->toBe(60);

    $job->job->attempts = 2;
    $job->handle(app(\App\Domains\Appointments\Services\AppointmentReminderService::class));
    expect($job->job->releaseDelay)->toBe(300);

    $job->job->attempts = 3;
    expect(fn () => $job->handle(app(\App\Domains\Appointments\Services\AppointmentReminderService::class)))->not->toThrow(Throwable::class);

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

it('can succeed after a transient released attempt without a final failure audit', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, ['reminder_job_id' => $jobId]);
    $this->channel->failuresRemaining = 1;
    $job = (new SendAppointmentReminderJob($appointment->id, $jobId))->withFakeQueueInteractions();

    $job->job->attempts = 1;
    $job->handle(app(\App\Domains\Appointments\Services\AppointmentReminderService::class));
    expect($job->job->releaseDelay)->toBe(60);

    $job->job->attempts = 2;
    $job->handle(app(\App\Domains\Appointments\Services\AppointmentReminderService::class));

    expect($this->channel->attempts)->toBe(2)
        ->and($this->channel->messages)->toHaveCount(1)
        ->and($appointment->fresh()->reminder_sent_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'reminder.failed_final')->count())->toBe(0);
});

it('keeps relative-mode arming at start minus 24 hours even when reminder_time is stored', function (string $zone): void {
    reminderUseZone($zone);

    [$therapist, $profile] = reminderTherapist();
    $profile->forceFill([
        'reminder_mode' => ReminderMode::Relative,
        'reminder_time' => '20:00:00',
    ])->save();
    $patient = reminderPatient($therapist);

    $appointment = app(AppointmentService::class)->create(
        reminderCreateData($therapist, $patient, '2026-07-24', '14:30:00'),
    );

    expect($appointment->reminder_job_id)->not->toBeNull();

    Queue::assertPushed(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use ($appointment): bool {
        return $job->appointmentId === $appointment->id
            && $job->delay?->format('Y-m-d H:i:s') === '2026-07-23 14:30:00';
    });
})->with('engine zones');

it('does not arm a delayed job for a future-dated fixed-time appointment', function (string $zone): void {
    reminderUseZone($zone);

    [$therapist, $profile] = reminderTherapist();
    $profile->forceFill([
        'reminder_mode' => ReminderMode::FixedTime,
        'reminder_time' => '20:00:00',
    ])->save();
    $patient = reminderPatient($therapist);

    $appointment = app(AppointmentService::class)->create(
        reminderCreateData($therapist, $patient, '2026-07-24', '14:30:00'),
    );

    expect($appointment->reminder_job_id)->toBeNull()
        ->and($appointment->reminder_sent_at)->toBeNull();

    Queue::assertNotPushed(SendAppointmentReminderJob::class);
    expect(AuditLog::query()->where('action', 'reminder.armed')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'reminder.armed_immediate_fixed_time_fallback')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'reminder.skipped_less_than_24h')->count())->toBe(0);
})->with('engine zones');

it('arms an immediate fixed-time fallback for a same-day future slot after the cutoff', function (string $zone): void {
    reminderUseZone($zone);

    [$therapist, $profile] = reminderTherapist();
    $profile->forceFill([
        'reminder_mode' => ReminderMode::FixedTime,
        'reminder_time' => '09:00:00',
    ])->save();
    $patient = reminderPatient($therapist);
    $expectedSendAt = reminderNow()->addMinutes(10);

    $appointment = app(AppointmentService::class)->create(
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
        ->and($fallback->new_values['appointment_start'] ?? null)->toBe(Carbon::create(2026, 7, 22, 15, 0, 0, $zone)->toIso8601String())
        ->and(AuditLog::query()->where('action', 'reminder.skipped_fixed_time_passed')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'reminder.skipped_fixed_time_too_soon')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'reminder.armed')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'reminder.skipped_less_than_24h')->count())->toBe(0);
})->with('engine zones');

it('rejects settings save for fixed_time without a reminder time and never invokes the action', function (): void {
    [$therapist, $profile] = reminderTherapist();
    $this->actingAs($therapist);

    Livewire::test(PhysioSettingsRemindersTab::class)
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

it('rearms only this therapists future unsent non-walk-in scheduled appointments on timing save', function (string $zone): void {
    reminderUseZone($zone);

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
})->with('engine zones');

it('does not touch already-sent reminder columns when the therapist flips modes', function (string $zone): void {
    reminderUseZone($zone);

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
})->with('engine zones');

it('registers global appointment-reminders rate limiting on the send job', function (): void {
    $job = new SendAppointmentReminderJob(1, (string) Str::uuid());
    $middleware = $job->middleware();

    expect($middleware)->toHaveCount(1)
        ->and($middleware[0])->toBeInstanceOf(RateLimited::class);

    $limiterName = new \ReflectionProperty($middleware[0], 'limiterName');
    expect($limiterName->getValue($middleware[0]))->toBe('appointment-reminders');
});

it('sends the pasted link in variable five when both a link and a pin exist', function (): void {
    [$therapist, $profile] = reminderTherapist('Maya', 'Haddad');
    $location = $profile->locations()->create([
        'name' => 'Hamra',
        'address' => '123 Hamra Street',
        'phone' => '+96170123456',
        'maps_url' => 'https://maps.app.goo.gl/HamraListing',
        'latitude' => '33.8959203',
        'longitude' => '35.4784300',
        'is_default' => true,
    ]);
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Clinic->value,
        'therapist_location_id' => $location->id,
    ]);

    app(AppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    expect($this->channel->messages[0]->variables['5'])
        ->toBe('123 Hamra Street — https://maps.app.goo.gl/HamraListing')
        ->not->toContain('api=1');
});

it('generates a coordinate URL in variable five when only a pin exists', function (): void {
    [$therapist, $profile] = reminderTherapist('Maya', 'Haddad');
    $location = $profile->locations()->create([
        'name' => 'Hamra',
        'address' => null,
        'phone' => '+96170123456',
        'maps_url' => null,
        'latitude' => '33.8959203',
        'longitude' => '35.4784300',
        'is_default' => true,
    ]);
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Clinic->value,
        'therapist_location_id' => $location->id,
    ]);

    app(AppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    expect($this->channel->messages[0]->variables['5'])
        ->toBe('https://www.google.com/maps/search/?api=1&query=33.8959203,35.47843');

    // Generated at render time, never written back to the row.
    expect($location->fresh()->maps_url)->toBeNull();
});

it('falls back to plain address text in variable five when neither a link nor a pin exists', function (): void {
    [$therapist, $profile] = reminderTherapist('Maya', 'Haddad');
    $location = $profile->locations()->create([
        'name' => 'Hamra',
        'address' => '123 Hamra Street',
        'phone' => '+96170123456',
        'maps_url' => null,
        'latitude' => null,
        'longitude' => null,
        'is_default' => true,
    ]);
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Clinic->value,
        'therapist_location_id' => $location->id,
    ]);

    app(AppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    expect($this->channel->messages[0]->variables['5'])->toBe('123 Hamra Street');
});

// ─── Therapist title (booking pass UX3) ────────────────────────────────────

it('keeps every reminder variable byte identical when the therapist has no title', function (): void {
    [$therapist, $profile] = reminderTherapist('Maya', 'Haddad');
    expect($profile->fresh()->title)->toBeNull();
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'date' => '2026-09-02',
        'time' => '14:30:00',
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Private->value,
    ]);

    app(AppointmentReminderService::class)->send($appointment->id, $jobId, 1);
    $variables = $this->channel->messages[0]->variables;

    // Variable 4 is still exactly the account name, as before titles existed.
    expect($variables['4'])->toBe('Maya Haddad')
        ->and($variables['4'])->toBe($therapist->fullName())
        ->and($variables['2'])->toBe('Sep 2, 2026')
        ->and($variables['3'])->toBe('2:30 PM');
});

it('puts the chosen title before the name in reminder variable four, and a custom name still wins', function (): void {
    [$therapist, $profile] = reminderTherapist('Maya', 'Haddad');
    $profile->forceFill(['title' => 'dr'])->save();
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, ['reminder_job_id' => $jobId, 'location_type' => AppointmentLocationType::Private->value]);

    app(AppointmentReminderService::class)->send($appointment->id, $jobId, 1);
    expect($this->channel->messages[0]->variables['4'])->toBe('Dr. Maya Haddad');

    $profile->forceFill(['reminder_display_name' => 'Maya Physio Clinic'])->save();
    expect(App\Domains\Therapists\Presenters\TherapistProfilePresenter::reminderDisplayName($profile->fresh(), $therapist))->toBe('Maya Physio Clinic');
});
