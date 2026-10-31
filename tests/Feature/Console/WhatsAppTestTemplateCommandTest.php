<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config([
        // The command always uses Meta, whatever the bound provider is.
        'services.whatsapp_provider' => 'twilio',
        'services.meta_whatsapp.access_token' => 'test-system-user-token',
        'services.meta_whatsapp.phone_number_id' => '1448175831706017',
        'services.meta_whatsapp.base_url' => 'https://graph.facebook.com',
    ]);
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.TEST']]])]);
});

afterEach(function (): void {
    app()->detectEnvironment(fn () => 'testing');
});

/**
 * @return array<string, mixed>
 */
function sentTemplate(): array
{
    $sent = null;
    Http::assertSent(function (Request $request) use (&$sent): bool {
        $sent = $request->data();

        return true;
    });

    return $sent['template'];
}

/**
 * @param  array<string, mixed>  $template
 * @return array{body: int, buttons: list<string>}
 */
function templateShape(array $template): array
{
    $body = 0;
    $buttons = [];

    foreach ($template['components'] ?? [] as $component) {
        if ($component['type'] === 'body') {
            $body = count($component['parameters']);
        } else {
            $buttons[] = $component['index'];
        }
    }

    return ['body' => $body, 'buttons' => $buttons];
}

it('refuses to run in production without calling Meta', function (): void {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('whatsapp:test-template', ['template' => 'login_ready', 'phone' => '+96170111111'])
        ->expectsOutputToContain('does not run in production')
        ->assertFailed();

    Http::assertNothingSent();
});

it('runs in staging', function (): void {
    app()->detectEnvironment(fn () => 'staging');

    $this->artisan('whatsapp:test-template', ['template' => 'account_locked', 'phone' => '+96170111111'])->assertSuccessful();

    Http::assertSentCount(1);
});

it('refuses an unknown template and lists the approved names', function (): void {
    $this->artisan('whatsapp:test-template', ['template' => 'nope', 'phone' => '+96170111111'])
        ->expectsOutputToContain('appointment_reminder_private')
        ->assertFailed();

    Http::assertNothingSent();
});

it('refuses a number that is not international', function (): void {
    $this->artisan('whatsapp:test-template', ['template' => 'login_ready', 'phone' => '12'])->assertFailed();

    Http::assertNothingSent();
});

it('sends each approved template with the parameter count and buttons it was approved with', function (string $name, string $metaName, int $body, array $buttons): void {
    $this->artisan('whatsapp:test-template', ['template' => $name, 'phone' => '03 123 456'])
        ->expectsOutputToContain('Sent '.$metaName)
        ->assertSuccessful();

    $template = sentTemplate();

    expect($template['name'])->toBe($metaName)
        ->and($template['language']['code'])->toBe('en')
        ->and(templateShape($template))->toBe(['body' => $body, 'buttons' => $buttons]);

    Http::assertSent(fn (Request $request): bool => $request['to'] === '9613123456');
})->with([
    'clinic reminder' => ['appointment_reminder', 'appointment_reminder', 12, ['0', '1']],
    'private reminder' => ['appointment_reminder_private', 'appointment_reminder_private', 10, ['0']],
    'subscription expiry by alias' => ['subscription_expiry', 'subscription_expirysubscription_reminder___', 2, []],
    'login ready' => ['login_ready', 'login_ready', 0, ['0']],
    'account locked' => ['account_locked', 'account_locked', 0, []],
    'account activation' => ['account_activation', 'account_activation', 0, ['0']],
    'verification code' => ['verification_code', 'verification_code', 1, ['0']],
]);
