<?php

declare(strict_types=1);

use App\Domains\Automation\AutomationServiceProvider;
use App\Domains\Automation\Channels\GuardedMessageChannel;
use App\Domains\Automation\Channels\MetaWhatsAppChannel;
use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\DTO\WhatsAppTemplateMessage;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Exceptions\MetaWhatsAppApiException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Users\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config([
        'services.meta_whatsapp.access_token' => 'test-system-user-token',
        'services.meta_whatsapp.phone_number_id' => '1448175831706017',
        'services.meta_whatsapp.api_version' => 'v26.0',
        'services.meta_whatsapp.base_url' => 'https://graph.facebook.com',
        'services.meta_whatsapp.app_secret' => 'test-app-secret',
    ]);
});

afterEach(function (): void {
    app()->detectEnvironment(fn () => 'testing');
});

function metaFakeGraph(string $wamid = 'wamid.TEST123'): void
{
    Http::fake([
        'graph.facebook.com/*' => Http::response(['messaging_product' => 'whatsapp', 'messages' => [['id' => $wamid]]]),
    ]);
}

function metaChannel(): MetaWhatsAppChannel
{
    return app(MetaWhatsAppChannel::class);
}

// ─── Binding ───────────────────────────────────────────────────────────────

it('binds Meta as the only channel, behind the send budget', function (): void {
    (new AutomationServiceProvider(app()))->register();

    $channel = app(IMessageChannel::class);

    expect($channel)->toBeInstanceOf(GuardedMessageChannel::class)
        ->and($channel->inner())->toBeInstanceOf(MetaWhatsAppChannel::class);
});

it('refuses Meta in production without its token and app secret', function (): void {
    config(['services.meta_whatsapp.access_token' => '', 'services.meta_whatsapp.app_secret' => '']);
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => (new AutomationServiceProvider(app()))->boot())
        ->toThrow(RuntimeException::class, 'META_WA_ACCESS_TOKEN, META_APP_SECRET');
});

// ─── Payload ───────────────────────────────────────────────────────────────

it('sends a template by name and language with body and URL button parameters', function (): void {
    metaFakeGraph();

    metaChannel()->send(new MessageData(
        to: '+96170111111',
        body: '',
        template: new WhatsAppTemplateMessage(WhatsAppTemplate::AppointmentReminder, 'en', ["Rana\nSaleh", 'Aug 1, 2026'], [1 => 'contactcode', 0 => 'mapcode']),
    ));

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request): bool {
        expect($request->url())->toBe('https://graph.facebook.com/v26.0/1448175831706017/messages')
            ->and($request->header('Authorization')[0] ?? null)->toBe('Bearer test-system-user-token')
            ->and($request->data())->toBe([
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => '96170111111',
                'type' => 'template',
                'template' => [
                    'name' => 'appointment_reminder',
                    'language' => ['code' => 'en'],
                    'components' => [
                        ['type' => 'body', 'parameters' => [
                            ['type' => 'text', 'text' => 'Rana Saleh'],
                            ['type' => 'text', 'text' => 'Aug 1, 2026'],
                        ]],
                        ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => 'mapcode']]],
                        ['type' => 'button', 'sub_type' => 'url', 'index' => '1', 'parameters' => [['type' => 'text', 'text' => 'contactcode']]],
                    ],
                ],
            ]);

        return true;
    });
});

it('sends verification_code with the code in the body and the copy code button', function (): void {
    metaFakeGraph();

    metaChannel()->send(new MessageData(to: 'whatsapp:+96171123456', body: '', template: WhatsAppTemplateMessage::verificationCode('482913')));

    Http::assertSent(fn (Request $request): bool => $request['to'] === '96171123456'
        && $request['template']['name'] === 'verification_code'
        && $request['template']['language'] === ['code' => 'en']
        && $request['template']['components'] === [
            ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => '482913']]],
            ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => '482913']]],
        ]);
});

it('sends subscription expiry under its exact approved name', function (): void {
    metaFakeGraph();

    metaChannel()->send(new MessageData(to: '+96170111111', body: '', template: new WhatsAppTemplateMessage(WhatsAppTemplate::SubscriptionExpiry, bodyParameters: ['Dr. Maya', 'Dr. Maya'])));

    Http::assertSent(fn (Request $request): bool => $request['template']['name'] === 'subscription_expirysubscription_reminder___'
        && $request['template']['language'] === ['code' => 'en']);
});

it('omits components for a template with no parameters', function (): void {
    metaFakeGraph();

    metaChannel()->send(new MessageData(to: '+96170111111', body: '', template: new WhatsAppTemplateMessage(WhatsAppTemplate::AccountLocked)));

    Http::assertSent(fn (Request $request): bool => $request['template'] === ['name' => 'account_locked', 'language' => ['code' => 'en']]);
});

// ─── Recipient ─────────────────────────────────────────────────────────────

it('converts a bare Lebanese local number for the send only and never writes it back', function (): void {
    metaFakeGraph();
    $user = User::factory()->patient()->create();
    $user->forceFill(['phone' => '03123456'])->saveQuietly();

    metaChannel()->send(new MessageData(to: (string) $user->phone, body: '', template: new WhatsAppTemplateMessage(WhatsAppTemplate::AccountLocked)));

    Http::assertSent(fn (Request $request): bool => $request['to'] === '9613123456');
    expect($user->fresh()->phone)->toBe('03123456');
});

it('refuses a number that is not international without calling Meta', function (): void {
    metaFakeGraph();

    expect(fn () => metaChannel()->send(new MessageData(to: '12345', body: '', template: new WhatsAppTemplateMessage(WhatsAppTemplate::AccountLocked))))
        ->toThrow(MessageDeliveryException::class, 'is not a valid international number');

    Http::assertNothingSent();
});

it('refuses a message without a Meta template, and logs it as not sent', function (): void {
    metaFakeGraph();

    expect(fn () => metaChannel()->send(new MessageData(to: '+96170111111', body: '', context: new MessageContext(MessageContext::USER, 7))))
        ->toThrow(MessageDeliveryException::class, 'Meta template is not set');

    Http::assertNothingSent();

    $row = OutboundMessage::query()->sole();
    expect($row->status)->toBe(OutboundMessage::STATUS_FAILED)
        ->and($row->error_code)->toBe('no_template')
        ->and($row->provider_sid)->toBeNull()
        ->and($row->template_key)->toBe('other')
        ->and($row->context_id)->toBe(7)
        ->and($row->recipient_hash)->not->toBeNull();
});

it('refuses a number that is not international, and logs it as not sent', function (): void {
    metaFakeGraph();

    expect(fn () => metaChannel()->send(new MessageData(to: 'not a phone', body: '', template: new WhatsAppTemplateMessage(WhatsAppTemplate::AccountLocked))))
        ->toThrow(MessageDeliveryException::class, 'not a valid international number');

    Http::assertNothingSent();

    $row = OutboundMessage::query()->sole();
    expect($row->status)->toBe(OutboundMessage::STATUS_FAILED)
        ->and($row->error_code)->toBe('invalid_number')
        ->and($row->template_key)->toBe('account_locked')
        ->and($row->recipient_hash)->toBeNull();
});

it('refuses a Lebanese landline without calling Meta, and logs it as invalid_number', function (string $landline): void {
    metaFakeGraph();

    expect(fn () => metaChannel()->send(new MessageData(to: $landline, body: '', template: new WhatsAppTemplateMessage(WhatsAppTemplate::AccountLocked))))
        ->toThrow(MessageDeliveryException::class, 'cannot receive WhatsApp (landline)');

    Http::assertNothingSent();
    expect(OutboundMessage::query()->sole()->error_code)->toBe('invalid_number');
})->with(['+9617349737', '+9611234567']);

it('still sends to 03 and 8 digit Lebanese mobiles', function (string $mobile): void {
    metaFakeGraph();

    metaChannel()->send(new MessageData(to: $mobile, body: '', template: new WhatsAppTemplateMessage(WhatsAppTemplate::AccountLocked)));

    Http::assertSent(fn (Request $request): bool => $request['to'] === ltrim($mobile, '+'));
})->with(['+9613123456', '+96171123456', '+96181123456']);

// ─── Results ───────────────────────────────────────────────────────────────

it('logs the accepted wamid in outbound_messages under its template key, with its context', function (): void {
    metaFakeGraph('wamid.ABC');
    $user = User::factory()->therapist()->create();

    metaChannel()->send(new MessageData(
        to: '+96170111111',
        body: '',
        therapistId: (int) $user->id,
        userId: (int) $user->id,
        template: new WhatsAppTemplateMessage(WhatsAppTemplate::LoginReady, buttonParameters: [0 => 'login']),
        context: new MessageContext(MessageContext::USER, 42),
    ));

    $row = OutboundMessage::query()->sole();
    expect($row->provider_sid)->toBe('wamid.ABC')
        ->and($row->provider)->toBe('meta')
        ->and($row->channel)->toBe('whatsapp')
        ->and($row->template_key)->toBe('login_ready')
        ->and($row->status)->toBe(OutboundMessage::STATUS_QUEUED)
        ->and($row->sent_at)->not->toBeNull()
        ->and($row->therapist_id)->toBe($user->id)
        ->and($row->user_id)->toBe($user->id)
        ->and($row->context_type)->toBe('user')
        ->and($row->context_id)->toBe(42);
});

it('keys every approved template with the key rows logged before Meta use, so analytics groups stay the same', function (WhatsAppTemplate $template, string $key): void {
    metaFakeGraph('wamid.'.$key);

    metaChannel()->send(new MessageData(to: '+96170111111', body: '', template: new WhatsAppTemplateMessage($template)));

    expect(OutboundMessage::query()->sole()->template_key)->toBe($key);
})->with([
    'clinic reminder' => [WhatsAppTemplate::AppointmentReminder, 'reminder_clinic'],
    'private reminder' => [WhatsAppTemplate::AppointmentReminderPrivate, 'reminder_private'],
    'subscription expiry' => [WhatsAppTemplate::SubscriptionExpiry, 'subscription_expiry'],
    'login ready' => [WhatsAppTemplate::LoginReady, 'login_ready'],
    'account locked' => [WhatsAppTemplate::AccountLocked, 'account_locked'],
    'activation' => [WhatsAppTemplate::AccountActivation, 'activation'],
    'verification code' => [WhatsAppTemplate::VerificationCode, 'otp'],
]);

it('turns a Graph error into a provider rejected delivery failure', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response([
        'error' => ['message' => '(#132000) Number of parameters does not match', 'code' => 132000, 'fbtrace_id' => 'trace1'],
    ], 400)]);

    try {
        metaChannel()->send(new MessageData(to: '+96170111111', body: '', template: new WhatsAppTemplateMessage(WhatsAppTemplate::AccountLocked)));
        $this->fail('Expected a delivery failure.');
    } catch (MessageDeliveryException $e) {
        expect($e->providerRejected())->toBeTrue()
            ->and($e->getPrevious())->toBeInstanceOf(MetaWhatsAppApiException::class)
            ->and($e->getPrevious()->graphCode)->toBe(132000)
            ->and($e->getMessage())->toContain('132000');
    }

    $row = OutboundMessage::query()->sole();
    expect($row->provider)->toBe('meta')
        ->and($row->template_key)->toBe('account_locked')
        ->and($row->status)->toBe(OutboundMessage::STATUS_FAILED)
        ->and($row->error_code)->toBe('132000')
        ->and($row->provider_sid)->toBeNull()
        ->and($row->failed_at)->not->toBeNull()
        ->and($row->sent_at)->toBeNull();
});

it('still delivers when the outbound log cannot be written', function (): void {
    metaFakeGraph('wamid.LOGFAIL');
    $broken = Mockery::mock(IOutboundMessageRepository::class);
    $broken->shouldReceive('recordAccepted')->once()->andThrow(new RuntimeException('database down'));
    $this->app->instance(IOutboundMessageRepository::class, $broken);

    metaChannel()->send(new MessageData(to: '+96170111111', body: '', template: new WhatsAppTemplateMessage(WhatsAppTemplate::AccountLocked)));

    Http::assertSentCount(1);
});
