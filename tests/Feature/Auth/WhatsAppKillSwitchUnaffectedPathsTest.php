<?php

declare(strict_types=1);

use App\Core\Auth\Actions\NotifyAccountLockoutAction;
use App\Core\Auth\Jobs\DispatchAccountLockoutNotificationJob;
use App\Core\Auth\Jobs\DispatchPasswordResetOtpJob;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Settings\Interface\Services\IAdminSettingService;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Bus;

beforeEach(function (): void {
    app(IAdminSettingService::class)->getOrCreate()->forceFill([
        'whatsapp_reminders_enabled' => false,
    ])->save();
});

it('still sends password reset otp when whatsapp reminders are disabled', function (): void {
    config(['services.twilio.whatsapp_otp_template' => 'HX_OTP_TEMPLATE']);

    $user = User::factory()->patient()->create([
        'phone' => '+96170123456',
        'account_claimed_at' => now(),
    ]);

    $this->mock(IMessageChannel::class)->shouldReceive('send')->once();

    (new DispatchPasswordResetOtpJob((int) $user->id, '123456', 'whatsapp', '+96170123456'))
        ->handle(app(IMessageChannel::class), app(\App\Domains\System_Loggings\Interface\Services\IAuditLogService::class));
});

it('still dispatches and sends account lockout whatsapp notifications when whatsapp reminders are disabled', function (): void {
    config(['services.twilio.whatsapp_account_locked_template' => 'HX_ACCOUNT_LOCKED_TEMPLATE']);

    $user = User::factory()->patient()->create([
        'email' => null,
        'phone' => '+96170123457',
    ]);

    Bus::fake();

    app(NotifyAccountLockoutAction::class)->execute($user->fresh());

    Bus::assertDispatched(DispatchAccountLockoutNotificationJob::class, function (DispatchAccountLockoutNotificationJob $job) use ($user): bool {
        return $job->userId === (int) $user->id
            && $job->deliveryChannel === 'whatsapp'
            && $job->phone === '+96170123457';
    });

    $this->mock(IMessageChannel::class)->shouldReceive('send')->once();

    (new DispatchAccountLockoutNotificationJob((int) $user->id, 'whatsapp', '+96170123457'))
        ->handle(app(IMessageChannel::class), app(\App\Domains\System_Loggings\Interface\Services\IAuditLogService::class));

    expect(AuditLog::query()
        ->where('action', 'user.account_lockout_notified')
        ->where('entity_id', $user->id)
        ->exists())->toBeTrue();
});
