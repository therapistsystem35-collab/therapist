<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Auth\Actions\SendLoginReadyMessageAction;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Services\NotificationDispatcher;
use App\Domains\PatientPortal\DTO\SendPatientActivationData;
use App\Domains\PatientPortal\Events\PatientPortalAccountCreated;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Therapists\Actions\ResendTherapistActivationAction;
use App\Domains\Therapists\Actions\SendTherapistActivationMessageAction;
use App\Domains\Therapists\DTO\ResendTherapistActivationData;
use App\Domains\Therapists\Events\TherapistAccountCreated;
use App\Domains\Therapists\Jobs\SendTherapistActivationWhatsAppJob;
use App\Domains\Therapists\Listeners\SendTherapistActivationMessageListener;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    app(AdminSettingService::class)->getOrCreate()->forceFill([
        'whatsapp_reminders_enabled' => false,
    ])->save();
});

it('skips patient login ready messages when whatsapp reminders are disabled', function (): void {
    config([
        'services.twilio.whatsapp_login_ready_template' => 'HX_LOGIN_READY_TEMPLATE',
        'app.url' => 'https://theralink.test',
    ]);

    $user = User::factory()->patient()->create([
        'phone' => '+96170123456',
        'role' => UserRole::Patient->value,
    ]);

    $this->mock(IMessageChannel::class)->shouldNotReceive('send');

    app(SendLoginReadyMessageAction::class)->execute($user);

    expect(AuditLog::query()
        ->where('action', 'patient.login_ready_message_skipped_whatsapp_disabled')
        ->where('entity_id', $user->id)
        ->exists())->toBeTrue()
        ->and(AuditLog::query()
            ->where('action', 'patient.login_ready_message_sent')
            ->where('entity_id', $user->id)
            ->exists())->toBeFalse();
});

it('skips therapist login ready messages when whatsapp reminders are disabled', function (): void {
    config([
        'services.twilio.whatsapp_login_ready_template' => 'HX_LOGIN_READY_TEMPLATE',
        'app.url' => 'https://theralink.test',
    ]);

    $user = User::factory()->therapist()->create([
        'phone' => '+96170123457',
        'role' => UserRole::Therapist->value,
    ]);

    $this->mock(IMessageChannel::class)->shouldNotReceive('send');

    app(SendLoginReadyMessageAction::class)->execute($user);

    expect(AuditLog::query()
        ->where('action', 'therapist.login_ready_message_skipped_whatsapp_disabled')
        ->where('entity_id', $user->id)
        ->exists())->toBeTrue()
        ->and(AuditLog::query()
            ->where('action', 'therapist.login_ready_message_sent')
            ->where('entity_id', $user->id)
            ->exists())->toBeFalse();
});

it('skips therapist activation listener sends when whatsapp reminders are disabled', function (): void {
    $user = User::factory()->therapist()->create([
        'phone' => '+96170123458',
    ]);

    $this->mock(IMessageChannel::class)->shouldNotReceive('send');

    app(SendTherapistActivationMessageListener::class)->handle(new TherapistAccountCreated($user));

    expect(AuditLog::query()
        ->where('action', 'therapist.activation_message_skipped_whatsapp_disabled')
        ->where('entity_id', $user->id)
        ->exists())->toBeTrue()
        ->and(AuditLog::query()
            ->where('action', 'therapist.activation_message_sent')
            ->where('entity_id', $user->id)
            ->exists())->toBeFalse();
});

it('skips therapist activation resends when whatsapp reminders are disabled', function (): void {
    Queue::fake();

    $actor = User::factory()->admin()->create();
    $user = User::factory()->therapist()->create([
        'phone' => '+96170123459',
    ]);
    $profile = TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
    ]);

    app(AccountActivationService::class)->issueActivationUrl($user);

    $this->mock(IMessageChannel::class)->shouldNotReceive('send');

    $result = app(ResendTherapistActivationAction::class)->execute(new ResendTherapistActivationData(
        therapistId: (int) $profile->id,
        actorUserId: (int) $actor->id,
    ));

    expect($result)->toBeTrue();
    Queue::assertPushed(SendTherapistActivationWhatsAppJob::class);

    (new SendTherapistActivationWhatsAppJob((int) $user->id, (int) $actor->id, true))->handle(
        app(SendTherapistActivationMessageAction::class),
        app(AccountActivationService::class),
        app(\App\Core\Audit\Services\AuditLogService::class),
    );

    expect(AuditLog::query()
        ->where('action', 'therapist.activation_message_skipped_whatsapp_disabled')
        ->where('entity_id', $user->id)
        ->exists())->toBeTrue()
        ->and(AuditLog::query()
            ->whereIn('action', ['therapist.activation_message_sent', 'therapist.activation_message_resent'])
            ->where('entity_id', $user->id)
            ->exists())->toBeFalse();
});

it('skips patient activation dispatch and logs when whatsapp reminders are disabled', function (): void {
    $logs = listenForLogEntries();

    $patient = User::factory()->patient()->create([
        'phone' => '+96170123460',
        'first_name' => 'Rana',
    ]);

    $this->mock(IMessageChannel::class)->shouldNotReceive('send');

    $result = app(NotificationDispatcher::class)->sendActivationMessage(
        $patient,
        'https://theralink.test/activate/token456',
        'token456',
    );

    expect($result)->toBeFalse();

    assertLogged($logs, 'notification.skipped_whatsapp_reminders_disabled', 'warning', function (array $context) use ($patient): bool {
        return ($context['user_id'] ?? null) === (int) $patient->id;
    });
});

it('skips patient activation wrapper before recording phone, issuing tokens, or dispatching events when whatsapp reminders are disabled', function (): void {
    Event::fake([PatientPortalAccountCreated::class]);

    $therapist = User::factory()->therapist()->create();
    $patientUser = User::factory()->patient()->create([
        'phone' => null,
    ]);
    $patient = Patient::factory()->create([
        'therapist_id' => $therapist->id,
        'user_id' => $patientUser->id,
    ]);

    $this->mock(IMessageChannel::class)->shouldNotReceive('send');

    app(AccountActivationService::class)->sendPatientActivationData(new SendPatientActivationData(
        patientId: (int) $patient->id,
        phone: '+96170123461',
        actorUserId: (int) $therapist->id,
    ));

    Event::assertNotDispatched(PatientPortalAccountCreated::class);

    expect($patientUser->fresh()->phone)->toBeNull()
        ->and(AccountActivationToken::query()->where('user_id', $patientUser->id)->exists())->toBeFalse()
        ->and(AuditLog::query()
            ->whereIn('action', ['patient.portal_activation_sent', 'patient.portal_activation_resent'])
            ->where('entity_id', $patient->id)
            ->exists())->toBeFalse();
});
