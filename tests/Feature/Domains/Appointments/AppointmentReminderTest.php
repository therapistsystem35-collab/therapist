<?php

declare(strict_types=1);

use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Interface\Services\IAppointmentReminderRecipientResolver;
use App\Domains\Appointments\Interface\Services\IAppointmentReminderService;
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
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Twilio\Exceptions\TwilioException;

final class RecordingAppointmentReminderChannel implements IMessageChannel
{
    /** @var list<MessageData> */
    public array $messages = [];

    public int $attempts = 0;

    public int $failuresRemaining = 0;

    public function send(MessageData $data): void
    {
        $this->attempts++;

        if ($this->failuresRemaining > 0) {
            $this->failuresRemaining--;

            $twilioFailure = new TwilioException('Simulated provider failure for +96170123456');

            throw new MessageDeliveryException(
                'WhatsApp delivery failed: '.$twilioFailure->getMessage(),
                (int) $twilioFailure->getCode(),
                $twilioFailure,
            );
        }

        $this->messages[] = $data;
    }
}

/**
 * @return array{User, TherapistProfile}
 */
function reminderTherapist(string $firstName = 'Maya', string $lastName = 'Haddad'): array
{
    $user = User::factory()->therapist()->create([
        'first_name' => $firstName,
        'middle_name' => null,
        'last_name' => $lastName,
    ]);
    assignTherapistBasicAutomationPlan($user);
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return [$user, $profile];
}

function reminderPatient(User $therapist, ?string $phone = '+96170111111'): Patient
{
    $user = User::factory()->patient()->create([
        'first_name' => 'Rana',
        'middle_name' => null,
        'last_name' => 'Saleh',
        'phone' => $phone,
    ]);

    return Patient::factory()->create([
        'user_id' => $user->id,
        'therapist_id' => $therapist->id,
    ]);
}

function reminderCreateData(
    User $therapist,
    ?Patient $patient,
    string $date,
    string $time = '14:30:00',
): CreateAppointmentData {
    return new CreateAppointmentData(
        therapistId: (int) $therapist->id,
        patientId: $patient?->id,
        guestPatientName: $patient === null ? 'Walk In' : null,
        date: $date,
        time: $time,
        duration: 45,
        type: AppointmentType::FollowUp,
        injuryId: null,
        notes: null,
        locationType: AppointmentLocationType::Clinic,
    );
}

function reminderAppointment(
    User $therapist,
    Patient $patient,
    array $overrides = [],
): AppointmentSchedule {
    return AppointmentSchedule::factory()->create(array_merge([
        'therapist_id' => $therapist->id,
        'patient_id' => $patient->id,
        'date' => '2026-08-01',
        'time' => '14:30:00',
        'status' => AppointmentStatus::Scheduled->value,
    ], $overrides));
}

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

it('does not arm a linked appointment created less than 24 hours away', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);

    $appointment = app(IAppointmentService::class)->create(
        reminderCreateData($therapist, $patient, '2026-07-23', '09:59:00'),
    );

    expect($appointment->reminder_job_id)->toBeNull();
    Queue::assertNotPushed(SendAppointmentReminderJob::class);
    expect(AuditLog::query()->where('action', 'reminder.skipped_less_than_24h')->count())->toBe(1);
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

it('invalidates and does not re-arm when rescheduled to less than 24 hours away', function (): void {
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $appointment = reminderAppointment($therapist, $patient, [
        'date' => '2026-07-25',
        'reminder_job_id' => (string) Str::uuid(),
        'reminder_sent_at' => now()->subDay(),
    ]);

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

    expect($appointment->fresh()->reminder_job_id)->toBeNull()
        ->and($appointment->fresh()->reminder_sent_at)->toBeNull();
    Queue::assertNotPushed(SendAppointmentReminderJob::class);
    expect(AuditLog::query()->where('action', 'reminder.skipped_less_than_24h')->count())->toBe(1);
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
            '2' => '2:30 PM',
            '3' => 'Maya Haddad',
            '4' => 'Clinic location',
            '5' => '+96170999999',
        ])
        ->and($appointment->fresh()->reminder_job_id)->toBeNull()
        ->and($appointment->fresh()->reminder_sent_at)->not->toBeNull();

    $sent = AuditLog::query()->where('action', 'reminder.sent')->first();
    expect($sent)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'reminder.sent')->count())->toBe(1)
        ->and($sent->new_values['template'] ?? null)->toBe('theralink_appointment_reminder')
        ->and($sent->new_values['content_sid'] ?? null)->toBe('HXfea8bae2f376b88e6c789c5d7b207e7a')
        ->and($sent->new_values['location_type'] ?? null)->toBe('clinic');
});

it('uses account full name for reminder variable three when no reminder display name override is saved', function (): void {
    [$therapist] = reminderTherapist('Maya', 'Haddad');
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Private->value,
    ]);

    app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    expect($this->channel->messages[0]->variables['3'])->toBe('Maya Haddad');
});

it('uses reminder_display_name override for reminder variable three when set', function (): void {
    [$therapist, $profile] = reminderTherapist('Maya', 'Haddad');
    $profile->forceFill(['reminder_display_name' => 'Dr. Maya'])->save();
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, [
        'reminder_job_id' => $jobId,
        'location_type' => AppointmentLocationType::Private->value,
    ]);

    app(IAppointmentReminderService::class)->send($appointment->id, $jobId, 1);

    expect($this->channel->messages[0]->variables['3'])->toBe('Dr. Maya');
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

    expect($this->channel->messages[0]->variables['3'])->toBe('Maya Haddad');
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

    expect($variables)->toHaveKeys(['1', '2', '3', '4', '5'])
        ->and($variables['4'])->toBe('123 Hamra Street, Beirut')
        ->and($variables['5'])->toBe('+96170123456')
        ->and($variables['4'])->not->toBe('')
        ->and($variables['5'])->not->toBe('');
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

    expect($variables['4'])->toBe('456 Verdun Ave')
        ->and($variables['5'])->toBe('+96170888888');
});

it('appends maps_url onto clinic reminder variable four when the location has a maps link', function (): void {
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

    expect($variables['4'])->toBe('456 Verdun Ave — https://maps.google.com/?q=456+Verdun+Ave')
        ->and($variables['4'])->not->toContain("\n")
        ->and($variables['4'])->not->toContain("\r")
        ->and($variables['4'])->not->toContain("\t")
        ->and($variables['5'])->toBe('+96170888888')
        ->and($variables)->toHaveKeys(['1', '2', '3', '4', '5']);
});

it('leaves clinic reminder variable four unchanged when maps_url is null', function (): void {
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

    expect($this->channel->messages[0]->variables['4'])->toBe('123 Hamra Street, Beirut');
});

it('never sends a three-variable payload for clinic appointment reminders', function (): void {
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

    expect(array_keys($variables))->toHaveCount(5)
        ->and($variables)->toHaveKeys(['1', '2', '3', '4', '5'])
        ->and($variables)->not->toHaveCount(3)
        ->and($variables['4'])->toBe('Clinic location')
        ->and($variables['5'])->toBe('Contact your clinic')
        ->and(collect($variables)->every(static fn (string $value): bool => trim($value) !== ''))->toBeTrue();
});

it('sends the private template SID when location_type is private', function (): void {
    [$therapist] = reminderTherapist('Maya', 'Haddad');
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
            '2' => '2:30 PM',
            '3' => 'Maya Haddad',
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
