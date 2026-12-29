<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Auth\Jobs\DispatchPasswordResetOtpJob;
use App\Core\Auth\Services\PasswordRecoveryService;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Users\Models\User;

it('audits password_recovery.no_email_on_file and returns true when skipping undeliverable email recovery', function (): void {
    $user = User::factory()->patient()->create([
        'email' => null,
        'phone' => '+96171234111',
    ]);

    $service = new PasswordRecoveryService(
        app(IMessageChannel::class),
        app(AuditLogService::class),
    );

    $method = new ReflectionMethod(PasswordRecoveryService::class, 'skipRecoveryWithoutDeliverableEmail');

    expect($method->invoke($service, $user))->toBeTrue();

    $log = AuditLog::query()
        ->where('action', 'password_recovery.no_email_on_file')
        ->where('entity_id', $user->id)
        ->sole();

    expect($log->new_values)->toMatchArray(['user_id' => (int) $user->id]);
});

it('detects users without a deliverable email address', function (): void {
    $service = new PasswordRecoveryService(
        app(IMessageChannel::class),
        app(AuditLogService::class),
    );

    $method = new ReflectionMethod(PasswordRecoveryService::class, 'userHasNoDeliverableEmail');

    $withEmail = User::factory()->patient()->make(['email' => 'user@theralink.test']);
    $withoutEmail = User::factory()->patient()->make(['email' => null]);
    $whitespaceEmail = User::factory()->patient()->make(['email' => '   ']);

    expect($method->invoke($service, $withEmail))->toBeFalse()
        ->and($method->invoke($service, $withoutEmail))->toBeTrue()
        ->and($method->invoke($service, $whitespaceEmail))->toBeTrue();
});

it('audits whatsapp delivery failure from the dispatch job', function (): void {
    $user = User::factory()->patient()->create([
        'email' => null,
        'phone' => '+96171234112',
        'account_claimed_at' => now(),
    ]);

    $user->forceFill([
        'otp_code' => bcrypt('123456'),
        'otp_expires_at' => now()->addMinutes(10),
        'otp_attempts' => 0,
    ])->save();

    $exception = new MessageDeliveryException('WhatsApp delivery failed: test');

    $channel = Mockery::mock(IMessageChannel::class);
    $channel->shouldReceive('send')
        ->once()
        ->andThrow($exception);

    $job = new DispatchPasswordResetOtpJob(
        (int) $user->id,
        '123456',
        'whatsapp',
        (string) $user->phone,
    );

    $job->handle($channel, app(AuditLogService::class));

    expect($user->fresh()->otp_code)->toBeNull();

    $log = AuditLog::query()
        ->where('action', 'password_recovery.whatsapp_delivery_failed')
        ->where('entity_id', $user->id)
        ->sole();

    expect($log->new_values)->toMatchArray([
        'user_id' => $user->id,
        'channel' => 'whatsapp',
        'exception' => 'WhatsApp delivery failed: test',
    ]);
});
