<?php

declare(strict_types=1);

use App\Domains\Automation\Channels\TwilioWhatsAppChannel;
use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Models\OutboundMessage;
use Carbon\CarbonImmutable;
use Twilio\Exceptions\TwilioException;
use Twilio\Security\RequestValidator;

beforeEach(function (): void {
    config([
        'services.twilio.whatsapp_from' => 'whatsapp:+96170000000',
        'services.twilio.whatsapp_appointment_reminder_template' => 'HXreminderclinic',
        'services.twilio.token' => 'test-auth-token',
        'services.twilio.status_callback_enabled' => false,
    ]);
});

function fakeTwilio(?Closure $create = null): object
{
    return new class($create)
    {
        public object $messages;

        public array $calls = [];

        public function __construct(?Closure $create)
        {
            $outer = $this;
            $this->messages = new class($outer, $create)
            {
                public function __construct(private object $outer, private ?Closure $create) {}

                public function create(string $to, array $options): object
                {
                    $this->outer->calls[] = [$to, $options];

                    return $this->create ? ($this->create)($to, $options) : (object) ['sid' => 'SMtest123', 'status' => 'queued'];
                }
            };
        }
    };
}

it('stores a row with the Twilio sid and template key after a successful send', function (): void {
    $client = fakeTwilio();
    (new TwilioWhatsAppChannel($client))->send(new MessageData(
        to: '+96171123456', body: '', variables: ['1' => 'x'], contentSid: 'HXreminderclinic', therapistId: null,
    ));

    $row = OutboundMessage::query()->firstOrFail();

    expect($row->provider_sid)->toBe('SMtest123')
        ->and($row->template_key)->toBe('reminder_clinic')
        ->and($row->status)->toBe('queued')
        ->and($client->calls)->toHaveCount(1)
        ->and($client->calls[0][1])->not->toHaveKey('statusCallback');
});

it('passes the status callback url only when enabled', function (): void {
    config(['services.twilio.status_callback_enabled' => true]);
    $client = fakeTwilio();

    (new TwilioWhatsAppChannel($client))->send(new MessageData(to: '+96171123456', body: '', variables: ['1' => 'x'], contentSid: 'HXreminderclinic'));

    expect($client->calls[0][1]['statusCallback'])->toBe(route('webhooks.twilio.status'));
});

it('never blocks or fails a send when the outbound log breaks', function (): void {
    $broken = new class implements IOutboundMessageRepository
    {
        public function recordAccepted(?string $providerSid, string $templateKey, ?int $therapistId, ?int $userId, string $providerStatus, string $provider = 'twilio', ?MessageContext $context = null, ?string $recipientHash = null): void
        {
            throw new RuntimeException('log table is down');
        }

        public function recordFailedSend(string $templateKey, ?int $therapistId, ?int $userId, ?string $errorCode, string $provider = 'twilio', ?MessageContext $context = null, ?string $recipientHash = null): void
        {
            throw new RuntimeException('log table is down');
        }

        public function applyReceipt(string $providerSid, string $providerStatus, ?string $errorCode): bool
        {
            return false;
        }

        public function applyStatus(string $providerSid, string $status, CarbonImmutable $at, ?string $errorCode = null, ?string $errorTitle = null): ?OutboundMessage
        {
            return null;
        }
    };
    $client = fakeTwilio();

    (new TwilioWhatsAppChannel($client, $broken))->send(new MessageData(to: '+96171123456', body: '', variables: ['1' => 'x'], contentSid: 'HXreminderclinic'));

    expect($client->calls)->toHaveCount(1);
});

it('records a failed row when Twilio rejects the message and still raises the delivery error', function (): void {
    $client = fakeTwilio(fn () => throw new TwilioException('rejected', 63016));

    expect(fn () => (new TwilioWhatsAppChannel($client))->send(new MessageData(to: '+96171123456', body: '', variables: ['1' => 'x'], contentSid: 'HXreminderclinic')))
        ->toThrow(MessageDeliveryException::class);

    $row = OutboundMessage::query()->firstOrFail();

    expect($row->status)->toBe('failed')
        ->and($row->provider_sid)->toBeNull()
        ->and($row->error_code)->toBe('63016')
        ->and($row->failed_at)->not->toBeNull();
});

function twilioSignature(string $url, array $params): string
{
    return (new RequestValidator('test-auth-token'))->computeSignature($url, $params);
}

it('rejects a status callback with a bad or missing signature', function (): void {
    OutboundMessage::query()->create(['template_key' => 'reminder_clinic', 'provider_sid' => 'SMabc', 'status' => 'queued', 'queued_at' => now()]);
    $params = ['MessageSid' => 'SMabc', 'MessageStatus' => 'delivered'];

    $this->post(route('webhooks.twilio.status'), $params)->assertForbidden();
    $this->post(route('webhooks.twilio.status'), $params, ['X-Twilio-Signature' => 'not-valid'])->assertForbidden();

    expect(OutboundMessage::query()->firstOrFail()->status)->toBe('queued');
});

it('applies delivery receipts with a valid signature and never moves a message backwards', function (): void {
    OutboundMessage::query()->create(['template_key' => 'reminder_clinic', 'provider_sid' => 'SMabc', 'status' => 'queued', 'queued_at' => now()]);
    $url = route('webhooks.twilio.status');

    $delivered = ['MessageSid' => 'SMabc', 'MessageStatus' => 'delivered'];
    $this->post($url, $delivered, ['X-Twilio-Signature' => twilioSignature($url, $delivered)])->assertNoContent();

    $row = OutboundMessage::query()->firstOrFail();
    expect($row->status)->toBe('delivered')->and($row->delivered_at)->not->toBeNull();

    $late = ['MessageSid' => 'SMabc', 'MessageStatus' => 'sent'];
    $this->post($url, $late, ['X-Twilio-Signature' => twilioSignature($url, $late)])->assertNoContent();

    expect(OutboundMessage::query()->firstOrFail()->status)->toBe('delivered');

    $failed = ['MessageSid' => 'SMabc', 'MessageStatus' => 'undelivered', 'ErrorCode' => '30008'];
    $this->post($url, $failed, ['X-Twilio-Signature' => twilioSignature($url, $failed)])->assertNoContent();

    $row = OutboundMessage::query()->firstOrFail();
    expect($row->status)->toBe('failed')->and($row->error_code)->toBe('30008')->and($row->failed_at)->not->toBeNull();
});

it('marks every Twilio row as provider twilio, the default for rows logged before Meta', function (): void {
    $client = fakeTwilio();

    (new TwilioWhatsAppChannel($client))->send(new MessageData(to: '+96171123456', body: '', variables: ['1' => 'x'], contentSid: 'HXreminderclinic'));

    expect(OutboundMessage::query()->sole()->provider)->toBe('twilio');
});

it('moves a Meta status forward only and keeps failed final', function (): void {
    $repository = app(IOutboundMessageRepository::class);
    $repository->recordAccepted('wamid.STATUS', 'reminder_clinic', null, null, 'accepted', 'meta');
    $at = CarbonImmutable::parse('2026-11-01 10:00:00');

    expect($repository->applyStatus('wamid.STATUS', 'delivered', $at))->not->toBeNull()
        ->and($repository->applyStatus('wamid.STATUS', 'sent', $at->addMinute()))->toBeNull()
        ->and($repository->applyStatus('wamid.STATUS', 'read', $at->addMinutes(2)))->not->toBeNull()
        ->and($repository->applyStatus('wamid.STATUS', 'failed', $at->addMinutes(3), '131026', 'Message undeliverable'))->not->toBeNull()
        ->and($repository->applyStatus('wamid.STATUS', 'delivered', $at->addMinutes(4)))->toBeNull()
        ->and($repository->applyStatus('wamid.UNKNOWN', 'delivered', $at))->toBeNull();

    $row = OutboundMessage::query()->where('provider_sid', 'wamid.STATUS')->sole();
    expect($row->status)->toBe('failed')
        ->and($row->delivered_at?->equalTo($at))->toBeTrue()
        ->and($row->read_at?->equalTo($at->addMinutes(2)))->toBeTrue()
        ->and($row->failed_at?->equalTo($at->addMinutes(3)))->toBeTrue()
        ->and($row->error_code)->toBe('131026')
        ->and($row->error_title)->toBe('Message undeliverable');
});

it('stores a Meta message id longer than a Twilio SID', function (): void {
    $wamid = 'wamid.'.str_repeat('HBgLOTYxNzExMjM0NTY3FQIAERgS', 4);

    app(IOutboundMessageRepository::class)->recordAccepted($wamid, 'otp', null, null, 'accepted', 'meta');

    expect(strlen($wamid))->toBeGreaterThan(64)
        ->and(OutboundMessage::query()->sole()->provider_sid)->toBe($wamid);
});
