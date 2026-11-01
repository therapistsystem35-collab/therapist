<?php

declare(strict_types=1);

use App\Domains\Automation\AutomationServiceProvider;
use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\DTO\WhatsAppTemplateMessage;
use App\Domains\Automation\Enums\WhatsAppDeferralReason;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Exceptions\WhatsAppSendDeferred;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Automation\Support\WhatsAppRecipientHash;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

require_once __DIR__.'/Support/WhatsAppSafetyTestHelpers.php';

beforeEach(function (): void {
    // TestCase binds a no-op channel; these tests need the real, guarded binding.
    (new AutomationServiceProvider(app()))->register();
    Carbon::setTestNow(Carbon::create(2026, 11, 2, 12, 0, 0, 'UTC'));
    config([
        'services.whatsapp_provider' => 'meta',
        'services.meta_whatsapp.access_token' => 'test-system-user-token',
        'services.meta_whatsapp.phone_number_id' => '1448175831706017',
        'services.meta_whatsapp.base_url' => 'https://graph.facebook.com',
    ]);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function guardedReminder(string $to = '+96170111111'): MessageData
{
    return new MessageData(
        to: $to,
        body: '',
        therapistId: null,
        template: new WhatsAppTemplateMessage(WhatsAppTemplate::LoginReady, buttonParameters: [0 => 'login']),
        context: new MessageContext(MessageContext::USER, 7),
    );
}

/** Graph refuses the first send with $code and accepts every send after it. */
function guardedGraphError(int $code): void
{
    Http::fake(['graph.facebook.com/*' => Http::sequence()
        ->push(['error' => ['code' => $code, 'message' => 'refused']], 400)
        ->whenEmpty(Http::response(['messages' => [['id' => 'wamid.OK']]]))]);
}

it('sends through the bound provider and stores only the HMAC of the number', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.OK']]])]);

    app(IMessageChannel::class)->send(guardedReminder());

    $row = OutboundMessage::query()->sole();

    expect($row->recipient_hash)->toBe(WhatsAppRecipientHash::fromE164('+96170111111'))
        ->and($row->recipient_hash)->not->toContain('70111111')
        ->and($row->toArray())->not->toHaveKey('recipient_hash');
});

it('sends nothing and writes no row when the budget defers', function (): void {
    Http::fake();
    waSafetyFillStandardSecond();

    expect(fn () => app(IMessageChannel::class)->send(guardedReminder()))
        ->toThrow(fn (WhatsAppSendDeferred $e) => expect($e->reason)->toBe(WhatsAppDeferralReason::WindowSecond));

    Http::assertNothingSent();
    expect(OutboundMessage::query()->count())->toBe(0);
});

it('turns a Meta throttle into a deferral, logs it at info and writes no failed row', function (int $code, WhatsAppDeferralReason $reason, bool $coolsDown): void {
    guardedGraphError($code);
    Log::spy();

    try {
        app(IMessageChannel::class)->send(guardedReminder());
        expect(false)->toBeTrue('expected a deferral');
    } catch (WhatsAppSendDeferred $e) {
        expect($e->reason)->toBe($reason)
            ->and($e->failedSend?->errorCode)->toBe((string) $code)
            ->and($e->failedSend?->templateKey)->toBe('login_ready')
            ->and($e->failedSend?->recipientHash)->toBe(WhatsAppRecipientHash::fromE164('+96170111111'))
            ->and($e->getPrevious())->toBeInstanceOf(MessageDeliveryException::class);
    }

    expect(OutboundMessage::query()->count())->toBe(0);
    Log::shouldHaveReceived('info')->with('whatsapp.send_throttled', Mockery::on(fn (array $context): bool => $context['graph_code'] === $code))->once();

    // A throughput throttle holds every standard send for the cooldown; pair rate does not.
    Carbon::setTestNow(now()->addSeconds(11));

    if ($coolsDown) {
        expect(fn () => app(IMessageChannel::class)->send(guardedReminder('+96170222222')))
            ->toThrow(fn (WhatsAppSendDeferred $e) => expect($e->reason)->toBe(WhatsAppDeferralReason::Cooldown));
    } else {
        app(IMessageChannel::class)->send(guardedReminder('+96170222222'));
        expect(OutboundMessage::query()->count())->toBe(1);
    }
})->with([
    '130429 throughput' => [130429, WhatsAppDeferralReason::MetaThroughput, true],
    '131048 spam rate' => [131048, WhatsAppDeferralReason::MetaThroughput, true],
    '80007 WABA rate' => [80007, WhatsAppDeferralReason::MetaThroughput, true],
    '131056 pair rate' => [131056, WhatsAppDeferralReason::MetaPairRate, false],
]);

it('passes a permanent Meta refusal through as a permanent delivery failure with its failed row', function (): void {
    guardedGraphError(131026);

    expect(fn () => app(IMessageChannel::class)->send(guardedReminder()))
        ->toThrow(fn (MessageDeliveryException $e) => expect($e->isPermanent())->toBeTrue());

    $row = OutboundMessage::query()->sole();
    expect($row->status)->toBe(OutboundMessage::STATUS_FAILED)
        ->and($row->error_code)->toBe('131026')
        ->and($row->recipient_hash)->toBe(WhatsAppRecipientHash::fromE164('+96170111111'));
});

it('applies the caps under Twilio too', function (): void {
    config(['services.whatsapp_provider' => 'twilio']);
    waSafetyFillStandardSecond();

    expect(fn () => app(IMessageChannel::class)->send(guardedReminder()))->toThrow(WhatsAppSendDeferred::class);
});

it('lets an urgent send through a full standard budget and a cooldown', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.OTP']]])]);
    waSafetyFillStandardSecond();
    app(\App\Domains\Automation\Services\WhatsAppSendBudget::class)->coolDown(60);

    app(IMessageChannel::class)->send(new MessageData(to: '+96170111111', body: '', template: WhatsAppTemplateMessage::verificationCode('123456')));
    app(IMessageChannel::class)->send(new MessageData(to: '+96170111111', body: '', template: new WhatsAppTemplateMessage(WhatsAppTemplate::AccountLocked)));

    Http::assertSentCount(2);
});
