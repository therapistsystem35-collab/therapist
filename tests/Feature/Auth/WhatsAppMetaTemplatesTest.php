<?php

declare(strict_types=1);

use App\Core\Audit\Services\AuditLogService;
use App\Core\Auth\Actions\SendLoginReadyMessageAction;
use App\Core\Auth\Jobs\DispatchAccountLockoutNotificationJob;
use App\Core\Auth\Jobs\DispatchPasswordResetOtpJob;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Therapists\Actions\SendTherapistActivationMessageAction;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

/**
 * Every auth and activation send carries its Meta template next to the unchanged Twilio fields,
 * so switching WHATSAPP_PROVIDER needs no caller change.
 */
beforeEach(function (): void {
    $this->channel = new class implements IMessageChannel
    {
        /** @var list<MessageData> */
        public array $sent = [];

        public function send(MessageData $data): void
        {
            $this->sent[] = $data;
        }
    };
    $this->app->instance(IMessageChannel::class, $this->channel);
    config([
        'services.twilio.whatsapp_login_ready_template' => 'HXloginready',
        'services.twilio.whatsapp_account_locked_template' => 'HXlocked',
        'services.twilio.whatsapp_otp_template' => 'HXotp',
        'services.twilio.whatsapp_activation_template' => 'HXactivation',
    ]);
});

it('sends login_ready with the login path as the button suffix', function (): void {
    $user = User::factory()->patient()->create(['phone' => '+96170111111']);

    app(SendLoginReadyMessageAction::class)->execute($user);

    $sent = $this->channel->sent[0];
    expect($sent->contentSid)->toBe('HXloginready')
        ->and($sent->variables['1'])->toEndWith('/login')
        ->and($sent->template?->template)->toBe(WhatsAppTemplate::LoginReady)
        ->and($sent->template->bodyParameters)->toBe([])
        ->and($sent->template->buttonParameters)->toBe([0 => 'login']);
});

it('sends account_locked with no parameters', function (): void {
    $user = User::factory()->patient()->create(['phone' => '+96170111111', 'email' => null]);

    (new DispatchAccountLockoutNotificationJob((int) $user->id, 'whatsapp', '+96170111111'))->handle($this->channel, app(AuditLogService::class));

    $sent = $this->channel->sent[0];
    expect($sent->contentSid)->toBe('HXlocked')
        ->and($sent->template?->template)->toBe(WhatsAppTemplate::AccountLocked)
        ->and($sent->template->bodyParameters)->toBe([])
        ->and($sent->template->buttonParameters)->toBe([]);
});

it('sends the password reset code through verification_code in English', function (): void {
    $user = User::factory()->patient()->create(['phone' => '+96170111111']);

    (new DispatchPasswordResetOtpJob((int) $user->id, '482913', 'whatsapp', '+96170111111'))->handle($this->channel, app(AuditLogService::class));

    $sent = $this->channel->sent[0];
    expect($sent->variables)->toBe(['1' => '482913'])
        ->and($sent->template?->template)->toBe(WhatsAppTemplate::VerificationCode)
        ->and($sent->template->language)->toBe('en')
        ->and($sent->template->bodyParameters)->toBe(['482913'])
        ->and($sent->template->buttonParameters)->toBe([0 => '482913']);
});

it('sends account_activation with the bare token as the button suffix', function (): void {
    $user = User::factory()->therapist()->create(['phone' => '+96170111111']);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    app(SendTherapistActivationMessageAction::class)->execute($user);

    $sent = $this->channel->sent[0];
    expect($sent->template?->template)->toBe(WhatsAppTemplate::AccountActivation)
        ->and($sent->template->buttonParameters)->toBe([0 => $sent->variables['1']])
        ->and($sent->variables['1'])->not->toContain('/');
});
