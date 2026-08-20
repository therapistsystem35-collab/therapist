<?php

declare(strict_types=1);

use App\Core\Auth\Actions\SendLoginReadyMessageAction;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Services\NotificationDispatcher;
use App\Domains\PatientPortal\Interface\Services\IAccountActivationService;
use App\Domains\Settings\Interface\Services\IAdminSettingService;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Actions\ResendTherapistActivationAction;
use App\Domains\Therapists\DTO\ResendTherapistActivationData;
use App\Domains\Therapists\Events\TherapistAccountCreated;
use App\Domains\Therapists\Listeners\SendTherapistActivationMessageListener;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;

beforeEach(function (): void {
    app(IAdminSettingService::class)->getOrCreate()->forceFill([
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
    $actor = User::factory()->admin()->create();
    $user = User::factory()->therapist()->create([
        'phone' => '+96170123459',
    ]);
    $profile = TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
    ]);

    app(IAccountActivationService::class)->issueActivationUrl($user);

    $this->mock(IMessageChannel::class)->shouldNotReceive('send');

    $result = app(ResendTherapistActivationAction::class)->execute(new ResendTherapistActivationData(
        therapistId: (int) $profile->id,
        actorUserId: (int) $actor->id,
    ));

    expect($result)->toBeFalse()
        ->and(AuditLog::query()
            ->where('action', 'therapist.activation_message_skipped_whatsapp_disabled')
            ->where('entity_id', $user->id)
            ->exists())->toBeTrue()
        ->and(AuditLog::query()
            ->whereIn('action', ['therapist.activation_message_sent', 'therapist.activation_message_resent'])
            ->where('entity_id', $user->id)
            ->exists())->toBeFalse();
});

it('skips patient activation dispatch and logs to LogBull when whatsapp reminders are disabled', function (): void {
    $logs = listenForLogBullEntries();

    $patient = User::factory()->patient()->create([
        'phone' => '+96170123460',
        'first_name' => 'Rana',
    ]);

    $this->mock(IMessageChannel::class)->shouldNotReceive('send');

    $result = app(NotificationDispatcher::class)->sendActivationMessage(
        $patient,
        'https://theralink.test/activate/token456',
    );

    expect($result)->toBeFalse();

    assertLogBullLogged($logs, 'notification.skipped_whatsapp_reminders_disabled', 'warning', function (array $context) use ($patient): bool {
        return ($context['user_id'] ?? null) === (int) $patient->id;
    });
});
