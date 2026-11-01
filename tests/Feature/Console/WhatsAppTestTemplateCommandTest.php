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
    \Carbon\Carbon::setTestNow();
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

it('refuses every number in staging and production while WHATSAPP_TEST_PHONES is empty', function (string $environment): void {
    app()->detectEnvironment(fn () => $environment);
    config(['services.whatsapp_test_phones' => '']);

    $this->artisan('whatsapp:test-template', ['template' => 'login_ready', 'phone' => '+96170111111'])
        ->expectsOutputToContain('only sends to a number in WHATSAPP_TEST_PHONES')
        ->assertFailed();

    Http::assertNothingSent();
})->with(['staging', 'production']);

it('sends in staging and production to a number in WHATSAPP_TEST_PHONES, written in any accepted form', function (string $environment, string $phone): void {
    app()->detectEnvironment(fn () => $environment);
    config(['services.whatsapp_test_phones' => ' +96171000000 , 70 111 111,not-a-number']);

    $this->artisan('whatsapp:test-template', ['template' => 'account_locked', 'phone' => $phone])
        ->expectsOutputToContain('Sent account_locked')
        ->assertSuccessful();

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request['to'] === '96170111111');
})->with([
    'staging, E.164' => ['staging', '+96170111111'],
    'staging, local form' => ['staging', '70 111 111'],
    'production, E.164' => ['production', '+96170111111'],
    'production, local form' => ['production', '70111111'],
]);

it('refuses a number not in WHATSAPP_TEST_PHONES in staging and production', function (string $environment): void {
    app()->detectEnvironment(fn () => $environment);
    config(['services.whatsapp_test_phones' => '+96170111111']);

    $this->artisan('whatsapp:test-template', ['template' => 'account_locked', 'phone' => '+96170111112'])
        ->expectsOutputToContain('only sends to a number in WHATSAPP_TEST_PHONES')
        ->assertFailed();

    Http::assertNothingSent();
})->with(['staging', 'production']);

it('sends to any number in local and testing, whatever WHATSAPP_TEST_PHONES says', function (string $environment): void {
    app()->detectEnvironment(fn () => $environment);
    config(['services.whatsapp_test_phones' => '+96170111111']);

    $this->artisan('whatsapp:test-template', ['template' => 'account_locked', 'phone' => '+96170999999'])->assertSuccessful();

    Http::assertSentCount(1);
})->with(['local', 'testing']);

it('refuses --local-links outside local and testing, writing nothing', function (string $environment): void {
    app()->detectEnvironment(fn () => $environment);
    config(['services.whatsapp_test_phones' => '+96170111111']);

    $this->artisan('whatsapp:test-template', ['template' => 'account_activation', '--local-links' => true])
        ->expectsOutputToContain('runs in local and testing only')
        ->assertFailed();

    Http::assertNothingSent();
    expect(App\Domains\PatientPortal\Models\AccountActivationToken::query()->count())->toBe(0);
})->with(['staging', 'production']);

it('asks for a phone when none is given', function (): void {
    $this->artisan('whatsapp:test-template', ['template' => 'login_ready'])
        ->expectsOutputToContain('Pass the phone number')
        ->assertFailed();

    Http::assertNothingSent();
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

it('prints button URLs live and on APP_URL with --local-links, sending nothing', function (string $name, string $live, string $local): void {
    config(['app.url' => 'http://localhost:8080']);

    $this->artisan('whatsapp:test-template', ['template' => $name, '--local-links' => true])
        ->expectsOutputToContain('live:  '.$live)
        ->expectsOutputToContain('local: '.$local)
        ->assertSuccessful();

    Http::assertNothingSent();
})->with([
    'login ready' => ['login_ready', 'https://theralink.cloud/login', 'http://localhost:8080/login'],
    'account locked' => ['account_locked', 'https://theralink.cloud/forgot-password', 'http://localhost:8080/forgot-password'],
    'subscription expiry' => ['subscription_expiry', 'https://theralink.cloud/physio-dashboard/subscription', 'http://localhost:8080/physio-dashboard/subscription'],
]);

it('says the verification code button opens no page with --local-links', function (): void {
    $this->artisan('whatsapp:test-template', ['template' => 'verification_code', '--local-links' => true])
        ->expectsOutputToContain('copy code button only')
        ->assertSuccessful();

    Http::assertNothingSent();
});

it('prints a deferral with its reason and retry time, exits 1 and queues nothing', function (): void {
    \Carbon\Carbon::setTestNow(\Carbon\Carbon::create(2026, 11, 2, 12, 0, 0, 'UTC'));
    \Illuminate\Support\Facades\Queue::fake();

    for ($i = 0; $i < 18; $i++) {
        \Illuminate\Support\Facades\RateLimiter::hit('whatsapp:send:second', 1);
    }

    $this->artisan('whatsapp:test-template', ['template' => 'login_ready', 'phone' => '+96170063104'])
        ->expectsOutputToContain('Deferred: window_second, retry in 1s. Nothing was queued.')
        ->assertExitCode(1);

    Http::assertNothingSent();
    \Illuminate\Support\Facades\Queue::assertNothingPushed();
});

it('still lets a verification code through a full standard budget', function (): void {
    \Carbon\Carbon::setTestNow(\Carbon\Carbon::create(2026, 11, 2, 12, 0, 0, 'UTC'));
    for ($i = 0; $i < 18; $i++) {
        \Illuminate\Support\Facades\RateLimiter::hit('whatsapp:send:second', 1);
    }

    $this->artisan('whatsapp:test-template', ['template' => 'verification_code', 'phone' => '+96170063104'])->assertSuccessful();

    Http::assertSentCount(1);
});
