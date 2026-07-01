<?php

declare(strict_types=1);

use App\Core\Auth\Services\PasswordRecoveryService;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Log;

it('logs password_recovery.no_email_on_file and returns true when skipping undeliverable email recovery', function (): void {
    Log::spy();

    $user = User::factory()->patient()->create([
        'email' => null,
        'phone' => '+96171234111',
    ]);

    $auditLogService = Mockery::mock(IAuditLogService::class);
    $auditLogService->shouldReceive('log')
        ->once()
        ->with(
            'password_recovery.no_email_on_file',
            Mockery::on(static fn (User $target): bool => (int) $target->id === (int) $user->id),
            null,
            [],
            ['user_id' => (int) $user->id],
        );

    $service = new PasswordRecoveryService(
        app(IMessageChannel::class),
        $auditLogService,
    );

    $method = new ReflectionMethod(PasswordRecoveryService::class, 'skipRecoveryWithoutDeliverableEmail');

    expect($method->invoke($service, $user))->toBeTrue();

    Log::shouldHaveReceived('info')
        ->once()
        ->with('PasswordReset: recovery skipped — no deliverable email on file', Mockery::on(static function (array $context) use ($user): bool {
            return ($context['user_id'] ?? null) === $user->id;
        }));
});

it('detects users without a deliverable email address', function (): void {
    $service = new PasswordRecoveryService(
        app(IMessageChannel::class),
        app(IAuditLogService::class),
    );

    $method = new ReflectionMethod(PasswordRecoveryService::class, 'userHasNoDeliverableEmail');

    $withEmail = User::factory()->patient()->make(['email' => 'user@theralink.test']);
    $withoutEmail = User::factory()->patient()->make(['email' => null]);
    $whitespaceEmail = User::factory()->patient()->make(['email' => '   ']);

    expect($method->invoke($service, $withEmail))->toBeFalse()
        ->and($method->invoke($service, $withoutEmail))->toBeTrue()
        ->and($method->invoke($service, $whitespaceEmail))->toBeTrue();
});

it('logs password_recovery.whatsapp_delivery_failed when auditing whatsapp delivery failure', function (): void {
    $user = User::factory()->patient()->create([
        'email' => null,
        'phone' => '+96171234112',
    ]);

    $exception = new \App\Domains\Automation\Exceptions\MessageDeliveryException('WhatsApp delivery failed: test');

    $auditLogService = Mockery::mock(IAuditLogService::class);
    $auditLogService->shouldReceive('log')
        ->once()
        ->with(
            'password_recovery.whatsapp_delivery_failed',
            Mockery::on(static fn (User $target): bool => (int) $target->id === (int) $user->id),
            null,
            [],
            Mockery::on(static function (array $context) use ($user): bool {
                return ($context['user_id'] ?? null) === $user->id
                    && ($context['channel'] ?? null) === 'whatsapp'
                    && ($context['exception'] ?? null) === 'WhatsApp delivery failed: test';
            }),
        );

    $service = new PasswordRecoveryService(
        app(IMessageChannel::class),
        $auditLogService,
    );

    $method = new ReflectionMethod(PasswordRecoveryService::class, 'auditWhatsappDeliveryFailure');
    $method->invoke($service, $user, 'whatsapp', $exception);
});
