<?php

declare(strict_types=1);

use App\Core\Audit\Services\AuditLogService;
use App\Core\Auth\Jobs\DispatchPasswordResetOtpJob;
use App\Domains\Automation\Actions\HandleInboundWhatsAppMessageAction;
use App\Domains\Automation\Actions\ProcessWhatsAppButtonReplyAction;
use App\Domains\Automation\Actions\ProcessWhatsAppStatusAction;
use App\Domains\Automation\Channels\MetaWhatsAppChannel;
use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\DTO\WhatsAppTemplateMessage;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Jobs\SendQueuedWhatsAppJob;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Automation\Models\WhatsAppOrphanEvent;
use App\Domains\Automation\Support\WhatsAppRecipientHash;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config([
        'services.meta_whatsapp.access_token' => 'test-system-user-token',
        'services.meta_whatsapp.phone_number_id' => '1448175831706017',
        'services.meta_whatsapp.base_url' => 'https://graph.facebook.com',
    ]);
});

function outboundRepository(): IOutboundMessageRepository
{
    return app(IOutboundMessageRepository::class);
}

it('never blocks or fails a send when the outbound log breaks', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.LOGBROKEN']]])]);
    app()->instance(IOutboundMessageRepository::class, new class implements IOutboundMessageRepository
    {
        public function recordAccepted(?string $providerSid, string $templateKey, ?int $therapistId, ?int $userId, string $providerStatus, string $provider = 'meta', ?MessageContext $context = null, ?string $recipientHash = null): void
        {
            throw new RuntimeException('log table is down');
        }

        public function recordFailedSend(string $templateKey, ?int $therapistId, ?int $userId, ?string $errorCode, string $provider = 'meta', ?MessageContext $context = null, ?string $recipientHash = null): void
        {
            throw new RuntimeException('log table is down');
        }

        public function recordNotSent(string $templateKey, ?int $therapistId, string $reason, ?MessageContext $context = null, ?string $recipientHash = null): void
        {
            throw new RuntimeException('log table is down');
        }

        public function existsForProviderSid(string $providerSid): bool
        {
            return false;
        }

        public function applyStatus(string $providerSid, string $status, CarbonImmutable $at, ?string $errorCode = null, ?string $errorTitle = null, array $details = []): ?OutboundMessage
        {
            return null;
        }

        public function recordButtonTap(string $providerSid, ?string $text, CarbonImmutable $at): bool
        {
            return false;
        }

        public function applyOrphanEvents(string $providerSid): int
        {
            return 0;
        }

        public function insertBackfill(array $attributes): bool
        {
            return false;
        }
    });

    app(MetaWhatsAppChannel::class)->send(new MessageData(to: '+96171123456', body: '', template: new WhatsAppTemplateMessage(WhatsAppTemplate::AccountLocked)));

    Http::assertSentCount(1);
});

it('moves a Meta status forward only and keeps failed final', function (): void {
    $repository = outboundRepository();
    $repository->recordAccepted('wamid.STATUS', 'reminder_clinic', null, null, 'accepted');
    $at = CarbonImmutable::parse('2026-11-01 10:00:00');

    expect($repository->applyStatus('wamid.STATUS', 'delivered', $at))->not->toBeNull()
        ->and($repository->applyStatus('wamid.STATUS', 'sent', $at->addMinute()))->toBeNull()
        ->and($repository->applyStatus('wamid.STATUS', 'read', $at->addMinutes(2)))->not->toBeNull()
        ->and($repository->applyStatus('wamid.STATUS', 'failed', $at->addMinutes(3), '131026', 'Message undeliverable', ['error_message' => 'Message undeliverable.', 'error_details' => 'Not on WhatsApp']))->not->toBeNull()
        ->and($repository->applyStatus('wamid.STATUS', 'delivered', $at->addMinutes(4)))->toBeNull()
        ->and($repository->applyStatus('wamid.UNKNOWN', 'delivered', $at))->toBeNull();

    $row = OutboundMessage::query()->where('provider_sid', 'wamid.STATUS')->sole();
    expect($row->provider)->toBe('meta')
        ->and($row->status)->toBe('failed')
        ->and($row->delivered_at?->equalTo($at))->toBeTrue()
        ->and($row->read_at?->equalTo($at->addMinutes(2)))->toBeTrue()
        ->and($row->failed_at?->equalTo($at->addMinutes(3)))->toBeTrue()
        ->and($row->last_status_at?->equalTo($at->addMinutes(3)))->toBeTrue()
        ->and($row->error_code)->toBe('131026')
        ->and($row->error_title)->toBe('Message undeliverable')
        ->and($row->error_message)->toBe('Message undeliverable.')
        ->and($row->error_details)->toBe('Not on WhatsApp');
});

it('keeps the first pricing Meta reports, even on a status that does not move the message', function (): void {
    $repository = outboundRepository();
    $repository->recordAccepted('wamid.PRICE', 'reminder_clinic', null, null, 'accepted');
    $at = CarbonImmutable::parse('2026-11-01 10:00:00');
    $repository->applyStatus('wamid.PRICE', 'delivered', $at);

    $repository->applyStatus('wamid.PRICE', 'sent', $at->subMinute(), details: ['pricing' => ['billable' => true, 'pricing_model' => 'PMP', 'category' => 'utility', 'type' => 'regular']]);

    $row = OutboundMessage::query()->sole();
    expect($row->status)->toBe('delivered')
        ->and($row->pricing_category)->toBe('utility')
        ->and($row->billable)->toBeTrue();
});

it('stores a Meta message id longer than 64 characters', function (): void {
    $wamid = 'wamid.'.str_repeat('HBgLOTYxNzExMjM0NTY3FQIAERgS', 4);

    outboundRepository()->recordAccepted($wamid, 'otp', null, null, 'accepted');

    expect(strlen($wamid))->toBeGreaterThan(64)
        ->and(OutboundMessage::query()->sole()->provider_sid)->toBe($wamid);
});

// ─── Button taps ───────────────────────────────────────────────────────────

it('counts button taps on the message row, once per delivered tap', function (): void {
    outboundRepository()->recordAccepted('wamid.TAP', 'reminder_clinic', null, null, 'accepted');
    $action = app(ProcessWhatsAppButtonReplyAction::class);

    $action->execute('wamid.REPLY1', 1_793_000_000, 'wamid.TAP', 'Map', null);
    $action->execute('wamid.REPLY1', 1_793_000_000, 'wamid.TAP', 'Map', null);
    $action->execute('wamid.REPLY2', 1_793_000_100, 'wamid.TAP', 'Therapist', null);

    $row = OutboundMessage::query()->sole();
    expect($row->button_taps)->toBe(2)
        ->and($row->last_button_text)->toBe('Therapist')
        ->and($row->last_button_at?->getTimestamp())->toBe(1_793_000_100)
        ->and(WhatsAppOrphanEvent::query()->count())->toBe(0);
});

// ─── Orphan webhook events ─────────────────────────────────────────────────

it('keeps statuses and taps for an unknown wamid and applies them when the row is inserted', function (): void {
    $status = app(ProcessWhatsAppStatusAction::class);
    $status->execute('wamid.EARLY', 'delivered', 1_793_000_050, null, null, ['raw' => ['id' => 'wamid.EARLY']]);
    $status->execute('wamid.EARLY', 'delivered', 1_793_000_050, null, null);
    $status->execute('wamid.EARLY', 'sent', 1_793_000_010, null, null, ['pricing' => ['billable' => false, 'pricing_model' => 'PMP', 'category' => 'utility', 'type' => 'free_customer_service']]);
    app(ProcessWhatsAppButtonReplyAction::class)->execute('wamid.REPLY', 1_793_000_090, 'wamid.EARLY', 'Map', null);

    expect(WhatsAppOrphanEvent::query()->count())->toBe(3)
        ->and(OutboundMessage::query()->count())->toBe(0);

    outboundRepository()->recordAccepted('wamid.EARLY', 'reminder_clinic', null, null, 'accepted');

    $row = OutboundMessage::query()->sole();
    expect($row->status)->toBe('delivered')
        ->and($row->delivered_at?->getTimestamp())->toBe(1_793_000_050)
        ->and($row->pricing_category)->toBe('utility')
        ->and($row->billable)->toBeFalse()
        ->and($row->button_taps)->toBe(1)
        ->and($row->last_button_text)->toBe('Map');
});

it('never stores an orphan for a known wamid whose status does not move', function (): void {
    outboundRepository()->recordAccepted('wamid.KNOWN', 'otp', null, null, 'accepted');
    $status = app(ProcessWhatsAppStatusAction::class);

    $status->execute('wamid.KNOWN', 'read', 1_793_000_050, null, null);
    $status->execute('wamid.KNOWN', 'delivered', 1_793_000_040, null, null);

    expect(WhatsAppOrphanEvent::query()->count())->toBe(0)
        ->and(OutboundMessage::query()->sole()->status)->toBe('read');
});

it('clears the raw object of old orphan events with the reminder log prune', function (): void {
    app(ProcessWhatsAppStatusAction::class)->execute('wamid.OLD', 'sent', 1_793_000_000, null, null, ['raw' => ['id' => 'wamid.OLD']]);
    WhatsAppOrphanEvent::query()->update(['created_at' => now()->subDays(31)]);

    $this->artisan('theralink:prune-whatsapp-reminder-log')
        ->expectsOutputToContain('1 orphan event(s)')
        ->assertSuccessful();

    expect(WhatsAppOrphanEvent::query()->sole()->raw)->toBeNull();
});

// ─── Sends that never reached Meta ─────────────────────────────────────────

it('logs a queued send dropped at its deadline as not sent', function (): void {
    Http::fake();
    $user = User::factory()->patient()->create();
    $job = new SendQueuedWhatsAppJob(new MessageData(
        to: '+96171123456',
        body: '',
        userId: (int) $user->id,
        template: new WhatsAppTemplateMessage(WhatsAppTemplate::LoginReady, buttonParameters: [0 => 'login']),
        context: new MessageContext(MessageContext::USER, (int) $user->id),
    ));
    $job->deferrals = 3;
    $job->deferredSince = now()->subHours(25)->getTimestamp();

    $job->handle(app(IMessageChannel::class), app(AdminSettingService::class), app(AuditLogService::class));

    Http::assertNothingSent();
    $row = OutboundMessage::query()->sole();
    expect($row->status)->toBe(OutboundMessage::STATUS_FAILED)
        ->and($row->error_code)->toBe('deferral_expired')
        ->and($row->template_key)->toBe('login_ready')
        ->and($row->user_id)->toBe($user->id)
        ->and($row->recipient_hash)->toBe(WhatsAppRecipientHash::fromE164('+96171123456'));
});

it('logs a deferred password reset code dropped after it expired as not sent', function (): void {
    Http::fake();
    $user = User::factory()->patient()->create(['phone' => '+96171123456', 'otp_code' => null]);
    $job = new DispatchPasswordResetOtpJob((int) $user->id, '482913', 'whatsapp', '+96171123456');
    $job->deferrals = 1;

    $job->handle(app(IMessageChannel::class), app(AuditLogService::class));

    Http::assertNothingSent();
    $row = OutboundMessage::query()->sole();
    expect($row->error_code)->toBe('deferral_expired')
        ->and($row->template_key)->toBe('otp')
        ->and($row->context_type)->toBe(MessageContext::USER)
        ->and($row->context_id)->toBe($user->id);
});

// ─── Auto reply ────────────────────────────────────────────────────────────

it('logs a refused auto reply as failed, with the sender hash', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Re-engagement message', 'code' => 131047]], 400)]);

    app(HandleInboundWhatsAppMessageAction::class)->execute('96171123456');

    $row = OutboundMessage::query()->sole();
    expect($row->template_key)->toBe(OutboundMessage::TEMPLATE_AUTO_REPLY)
        ->and($row->status)->toBe(OutboundMessage::STATUS_FAILED)
        ->and($row->error_code)->toBe('131047')
        ->and($row->recipient_hash)->toBe(WhatsAppRecipientHash::fromE164('+96171123456'));
});
