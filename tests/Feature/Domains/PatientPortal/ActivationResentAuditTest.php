<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\PatientPortal\Events\PatientPortalAccountCreated;
use App\Domains\PatientPortal\Listeners\SendActivationMessageListener;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\Queue;

/**
 * Regression: the "resent" audit was read from the listener's return value, which is always
 * null, so a resend that never went out was still logged as resent.
 *
 * @return array{patient: Patient, therapist: User, phone: string}
 */
function resentAuditPatientWithPriorLink(): array
{
    $therapist = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $phone = '+96171000042';

    $patient = app(PatientService::class)->createForTherapist(new CreatePatientData(
        therapistUserId: (int) $therapist->id,
        firstName: 'Resent',
        middleName: null,
        lastName: 'Patient',
        dateOfBirth: '1990-01-01',
        gender: 'female',
        phone: $phone,
        email: null,
    ), (int) $profile->user_id);

    // An earlier link makes the next send a resend.
    AccountActivationToken::query()->create([
        'user_id' => (int) $patient->user_id,
        'token_hash' => hash('sha256', 'earlier-link'),
        'expires_at' => now()->addDay(),
    ]);

    return ['patient' => $patient, 'therapist' => $therapist, 'phone' => $phone];
}

function resentAuditCount(Patient $patient): int
{
    return AuditLog::query()
        ->where('action', 'patient.portal_activation_resent')
        ->where('entity_id', $patient->id)
        ->count();
}

it('logs the resent audit once when a resend goes out', function (): void {
    test()->instance(IMessageChannel::class, new class implements IMessageChannel
    {
        public function send(MessageData $data): void {}
    });
    ['patient' => $patient, 'therapist' => $therapist, 'phone' => $phone] = resentAuditPatientWithPriorLink();

    app(AccountActivationService::class)->sendPatientActivation((int) $patient->id, $phone, (int) $therapist->id);

    expect(resentAuditCount($patient))->toBe(1);
});

it('does not log the resent audit when the resend fails to deliver', function (): void {
    test()->instance(IMessageChannel::class, new class implements IMessageChannel
    {
        public function send(MessageData $data): void
        {
            throw new MessageDeliveryException('Meta refused the message.');
        }
    });
    ['patient' => $patient, 'therapist' => $therapist, 'phone' => $phone] = resentAuditPatientWithPriorLink();

    app(AccountActivationService::class)->sendPatientActivation((int) $patient->id, $phone, (int) $therapist->id);

    expect(resentAuditCount($patient))->toBe(0);
});

it('sends the activation message from the standard WhatsApp queue, not the request', function (): void {
    Queue::fake();
    ['patient' => $patient, 'therapist' => $therapist, 'phone' => $phone] = resentAuditPatientWithPriorLink();

    app(AccountActivationService::class)->sendPatientActivation((int) $patient->id, $phone, (int) $therapist->id);

    Queue::assertPushedOn(
        (string) config('whatsapp.queues.standard'),
        CallQueuedListener::class,
        fn (CallQueuedListener $job): bool => $job->class === SendActivationMessageListener::class
            && $job->data[0] instanceof PatientPortalAccountCreated
            && $job->data[0]->patientId === (int) $patient->id
            && $job->data[0]->hadPriorSend === true,
    );
    expect(resentAuditCount($patient))->toBe(0);
});
