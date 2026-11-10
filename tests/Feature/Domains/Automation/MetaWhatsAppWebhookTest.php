<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Jobs\ProcessMetaWhatsAppWebhookJob;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

const WEBHOOK_PHONE_NUMBER_ID = '1448175831706017';

beforeEach(function (): void {
    config([
        'services.meta_whatsapp.access_token' => 'test-token',
        'services.meta_whatsapp.phone_number_id' => WEBHOOK_PHONE_NUMBER_ID,
        'services.meta_whatsapp.verify_token' => 'verify-me',
        'services.meta_whatsapp.app_secret' => 'app-secret',
    ]);
    Cache::flush();
});

function webhookFakeGraph(): void
{
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.REPLY']]])]);
}

/**
 * @param  array<string, mixed>  $value
 */
function webhookBody(array $value, string $phoneNumberId = WEBHOOK_PHONE_NUMBER_ID): string
{
    return (string) json_encode([
        'object' => 'whatsapp_business_account',
        'entry' => [[
            'id' => '1847330349596877',
            'changes' => [[
                'field' => 'messages',
                'value' => array_merge(['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => $phoneNumberId]], $value),
            ]],
        ]],
    ]);
}

function webhookPost(string $body, ?string $signature = null): Illuminate\Testing\TestResponse
{
    $signature ??= 'sha256='.hash_hmac('sha256', $body, 'app-secret');

    return test()->call('POST', '/webhooks/meta/whatsapp', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => $signature,
    ], $body);
}

function webhookMessageRow(string $wamid, ?MessageContext $context = null): void
{
    app(IOutboundMessageRepository::class)->recordAccepted($wamid, 'reminder_clinic', null, null, 'accepted', 'meta', $context);
}

// ─── Verification ──────────────────────────────────────────────────────────

it('answers the subscription check with the challenge', function (): void {
    $this->get('/webhooks/meta/whatsapp?hub.mode=subscribe&hub.verify_token=verify-me&hub.challenge=1158201444')
        ->assertOk()
        ->assertSeeText('1158201444');
});

it('refuses the subscription check with a wrong token', function (): void {
    $this->get('/webhooks/meta/whatsapp?hub.mode=subscribe&hub.verify_token=nope&hub.challenge=1158201444')
        ->assertForbidden();
});

// ─── Signature ─────────────────────────────────────────────────────────────

it('refuses a post with a missing or wrong signature', function (): void {
    Queue::fake();
    $body = webhookBody(['statuses' => [['id' => 'wamid.1', 'status' => 'delivered', 'timestamp' => '1790000000']]]);

    webhookPost($body, '')->assertUnauthorized();
    webhookPost($body, 'sha256='.hash_hmac('sha256', $body, 'wrong-secret'))->assertUnauthorized();
    webhookPost($body.' ', 'sha256='.hash_hmac('sha256', $body, 'app-secret'))->assertUnauthorized();

    Queue::assertNothingPushed();
});

it('accepts a signed post and queues only statuses and senders, never message text', function (): void {
    Queue::fake();

    webhookPost(webhookBody([
        'contacts' => [['wa_id' => '96170111111', 'profile' => ['name' => 'Rana']]],
        'messages' => [['from' => '96170111111', 'id' => 'wamid.IN', 'type' => 'text', 'text' => ['body' => 'my secret question']]],
        'statuses' => [['id' => 'wamid.1', 'status' => 'delivered', 'timestamp' => '1790000000']],
    ]))->assertOk();

    Queue::assertPushed(ProcessMetaWhatsAppWebhookJob::class, function (ProcessMetaWhatsAppWebhookJob $job): bool {
        return $job->inbound === [['from' => '96170111111', 'id' => 'wamid.IN', 'type' => 'text', 'timestamp' => 0, 'context_id' => null, 'button_text' => null, 'button_payload' => null]]
            && $job->statuses[0]['status'] === 'delivered'
            && ! str_contains(serialize($job), 'my secret question');
    });
});

it('ignores changes for another phone number', function (): void {
    Queue::fake();

    webhookPost(webhookBody(['statuses' => [['id' => 'wamid.1', 'status' => 'read', 'timestamp' => '1']]], '999'))->assertOk();

    Queue::assertNothingPushed();
});

// ─── Statuses ──────────────────────────────────────────────────────────────

it('moves statuses forward only', function (): void {
    webhookMessageRow('wamid.FWD');
    $sentAtAcceptance = OutboundMessage::query()->sole()->sent_at;

    webhookPost(webhookBody(['statuses' => [
        ['id' => 'wamid.FWD', 'status' => 'delivered', 'timestamp' => '1790000100'],
        ['id' => 'wamid.FWD', 'status' => 'sent', 'timestamp' => '1790000000'],
    ]]))->assertOk();

    $row = OutboundMessage::query()->sole();
    expect($row->status)->toBe('delivered')
        ->and($row->delivered_at?->timestamp)->toBe(1790000100)
        ->and($row->sent_at?->equalTo($sentAtAcceptance))->toBeTrue();

    webhookPost(webhookBody(['statuses' => [['id' => 'wamid.FWD', 'status' => 'read', 'timestamp' => '1790000200']]]));

    expect($row->fresh()->status)->toBe('read')
        ->and($row->fresh()->read_at?->timestamp)->toBe(1790000200);
});

it('audits a failed reminder once and keeps it marked as sent', function (): void {
    $appointment = AppointmentSchedule::factory()->create(['reminder_sent_at' => now(), 'status' => AppointmentStatus::Scheduled->value]);
    webhookMessageRow('wamid.FAIL', new MessageContext(MessageContext::APPOINTMENT, (int) $appointment->id));
    $failed = ['id' => 'wamid.FAIL', 'status' => 'failed', 'timestamp' => '1790000100', 'errors' => [['code' => 131026, 'title' => 'Message undeliverable']]];

    webhookPost(webhookBody(['statuses' => [$failed]]));
    webhookPost(webhookBody(['statuses' => [$failed, ['id' => 'wamid.FAIL', 'status' => 'delivered', 'timestamp' => '1790000200']]]));

    $row = OutboundMessage::query()->sole();
    expect($row->status)->toBe('failed')
        ->and($row->error_code)->toBe('131026')
        ->and($row->error_title)->toBe('Message undeliverable')
        ->and($appointment->fresh()->reminder_sent_at)->not->toBeNull();

    $audit = AuditLog::query()->where('action', 'reminder.delivery_failed')->sole();
    expect($audit->entity_id)->toBe($appointment->id)
        ->and($audit->new_values['error_code'])->toBe('131026')
        ->and($audit->new_values['failure_reason'])->toBe('delivery_failed')
        // The log keeps the analytics key; listeners still get the Meta template name.
        ->and($audit->new_values['template'])->toBe('appointment_reminder');
});

it('ignores a status for a message it never sent', function (): void {
    webhookPost(webhookBody(['statuses' => [['id' => 'wamid.UNKNOWN', 'status' => 'failed', 'timestamp' => '1']]]))->assertOk();

    expect(OutboundMessage::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'reminder.delivery_failed')->count())->toBe(0);
});

// ─── Inbound auto-reply ────────────────────────────────────────────────────

function webhookInbound(string $from, string $type = 'text'): void
{
    webhookPost(webhookBody(['messages' => [['from' => $from, 'id' => 'wamid.'.uniqid(), 'type' => $type, 'text' => ['body' => 'my private question']]]]))->assertOk();
}

it('auto-replies once per sender per 24 hours in both languages', function (): void {
    webhookFakeGraph();
    webhookInbound('96170555555');
    webhookInbound('96170555555');

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request['to'] === '96170555555'
        && $request['type'] === 'text'
        && str_contains($request['text']['body'], 'only sends TheraLink notifications')
        && str_contains($request['text']['body'], 'يرسل إشعارات TheraLink فقط')
        && ! str_contains($request['text']['body'], 'my private question'));

    expect(AuditLog::query()->where('action', 'whatsapp.inbound_autoreplied')->count())->toBe(1)
        ->and(OutboundMessage::query()->where('template_key', 'auto_reply')->where('provider', 'meta')->whereNull('therapist_id')->count())->toBe(1);

    Carbon::setTestNow(now()->addDay()->addMinute());
    Cache::flush();
    webhookInbound('96170555555');
    Http::assertSentCount(2);
    Carbon::setTestNow();
});

it('gives the therapist number when the sender is a patient with an upcoming appointment', function (): void {
    webhookFakeGraph();
    $therapist = User::factory()->therapist()->create();
    $therapist->forceFill(['phone' => '+96171222333'])->saveQuietly();
    $patientUser = User::factory()->patient()->create(['phone' => '+96170444444']);
    $patient = Patient::factory()->create(['user_id' => $patientUser->id, 'therapist_id' => $therapist->id]);
    AppointmentSchedule::factory()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => $patient->id,
        'date' => now()->addDays(3)->toDateString(),
        'status' => AppointmentStatus::Scheduled->value,
    ]);

    webhookInbound('96170444444');

    Http::assertSent(fn (Request $request): bool => str_contains($request['text']['body'], 'on +96171222333')
        && str_contains($request['text']['body'], 'على الرقم +96171222333'));
});

it('gives no therapist number to a stranger or for an old appointment', function (): void {
    webhookFakeGraph();
    $therapist = User::factory()->therapist()->create();
    $therapist->forceFill(['phone' => '+96171222333'])->saveQuietly();
    $patientUser = User::factory()->patient()->create(['phone' => '+96170666666']);
    $patient = Patient::factory()->create(['user_id' => $patientUser->id, 'therapist_id' => $therapist->id]);
    AppointmentSchedule::factory()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => $patient->id,
        'date' => now()->subDays(45)->toDateString(),
        'status' => AppointmentStatus::Completed->value,
    ]);

    webhookInbound('96170666666');
    webhookInbound('96170777777');

    Http::assertSentCount(2);
    Http::assertNotSent(fn (Request $request): bool => str_contains($request['text']['body'], '+96171222333'));
});

it('does not answer reactions', function (): void {
    webhookFakeGraph();
    webhookInbound('96170888888', 'reaction');

    Http::assertNothingSent();
});

it('tries again on the next message when the reply could not be sent', function (): void {
    Http::fakeSequence('graph.facebook.com/*')
        ->push(['error' => ['code' => 131047, 'message' => 'Re-engagement message']], 400)
        ->push(['messages' => [['id' => 'wamid.OK']]]);

    webhookInbound('96170999000');
    webhookInbound('96170999000');

    Http::assertSentCount(2);
});

// ─── Account events: quality, messaging limit, account updates ─────────────

const WEBHOOK_WABA_ID = '1847330349596877';

/**
 * @param  array<string, mixed>  $value
 */
function webhookAccountBody(string $field, array $value, string $wabaId = WEBHOOK_WABA_ID): string
{
    return (string) json_encode([
        'object' => 'whatsapp_business_account',
        'entry' => [['id' => $wabaId, 'time' => 1_762_000_000, 'changes' => [['field' => $field, 'value' => $value]]]],
    ]);
}

function webhookAlerts(\App\Domains\Notifications\Enums\System\SystemNotificationType $type): int
{
    return \App\Domains\Notifications\Models\Notification::query()->where('type', $type->value)->count();
}

describe('account events', function (): void {
    beforeEach(function (): void {
        config(['services.meta_whatsapp.waba_id' => WEBHOOK_WABA_ID]);
        User::factory()->admin()->create();
        Http::fake(['graph.facebook.com/*' => Http::response(['quality_rating' => 'GREEN', 'id' => WEBHOOK_PHONE_NUMBER_ID])]);
    });

    it('stores the limit from a quality update, alerts once on a change, and polls the quality rating', function (): void {
        webhookPost(webhookAccountBody('phone_number_quality_update', [
            'display_phone_number' => '17576000073',
            'event' => 'THROUGHPUT_UPGRADE',
            'current_limit' => 'TIER_2K',
        ]))->assertOk();

        $settings = app(\App\Domains\Settings\Services\AdminSettingService::class);
        $type = \App\Domains\Notifications\Enums\System\SystemNotificationType::WHATSAPP_LIMIT_CHANGED;

        expect($settings->whatsAppMessagingLimit())->toBe(2000)
            ->and($settings->whatsAppQualityRating())->toBe('GREEN')
            ->and(webhookAlerts($type))->toBe(1);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && str_contains($request->url(), 'fields=quality_rating'));

        // The same limit again changes nothing.
        webhookPost(webhookAccountBody('phone_number_quality_update', ['event' => 'THROUGHPUT_UPGRADE', 'current_limit' => 'TIER_2K']))->assertOk();
        expect(webhookAlerts($type))->toBe(1);

        // max_daily_conversations_per_business wins over current_limit.
        webhookPost(webhookAccountBody('phone_number_quality_update', ['event' => 'DOWNGRADE', 'current_limit' => 'TIER_2K', 'max_daily_conversations_per_business' => 250]))->assertOk();
        expect($settings->whatsAppMessagingLimit())->toBe(250)
            ->and(webhookAlerts($type))->toBe(2);

        $message = \App\Domains\Notifications\Models\Notification::query()->where('type', $type->value)->latest('id')->first()->message;
        expect($message)->toContain('2000')->toContain('250')->not->toContain('17576000073');
    });

    it('alerts on every account_update, once per event within the hour', function (): void {
        $type = \App\Domains\Notifications\Enums\System\SystemNotificationType::WHATSAPP_ACCOUNT_UPDATE;

        webhookPost(webhookAccountBody('account_update', ['phone_number' => '17576000073', 'event' => 'ACCOUNT_VIOLATION']))->assertOk();
        webhookPost(webhookAccountBody('account_update', ['phone_number' => '17576000073', 'event' => 'ACCOUNT_VIOLATION']))->assertOk();
        webhookPost(webhookAccountBody('account_update', ['event' => 'DISABLED_UPDATE']))->assertOk();

        $messages = \App\Domains\Notifications\Models\Notification::query()->where('type', $type->value)->pluck('message');

        expect($messages)->toHaveCount(2)
            ->and($messages->implode(' '))->toContain('ACCOUNT_VIOLATION')->toContain('DISABLED_UPDATE')->not->toContain('17576000073');
    });

    it('ignores account events for another WhatsApp Business Account', function (): void {
        Queue::fake();

        webhookPost(webhookAccountBody('account_update', ['event' => 'ACCOUNT_VIOLATION'], '999999999'))->assertOk();

        Queue::assertNotPushed(ProcessMetaWhatsAppWebhookJob::class);
    });

    it('queues account events with the statuses and inbound messages', function (): void {
        Queue::fake();

        webhookPost(webhookAccountBody('phone_number_quality_update', ['event' => 'ONBOARDING', 'current_limit' => 'TIER_250']))->assertOk();

        Queue::assertPushed(ProcessMetaWhatsAppWebhookJob::class, fn (ProcessMetaWhatsAppWebhookJob $job): bool => $job->statuses === []
            && $job->inbound === []
            && $job->account === [[
                'field' => 'phone_number_quality_update',
                'event' => 'ONBOARDING',
                'current_limit' => 'TIER_250',
                'max_daily_conversations_per_business' => null,
            ]]);
    });
});

// ─── Drop logging ──────────────────────────────────────────────────────────

/** Asserts a 'meta_whatsapp_webhook.dropped' warning with this reason and no sensitive strings in its context. */
function expectDroppedLog(string $reason, ?Closure $extra = null): void
{
    Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context = []) use ($reason, $extra): bool {
        if ($message !== 'meta_whatsapp_webhook.dropped' || ($context['reason'] ?? null) !== $reason) {
            return false;
        }

        $flat = (string) json_encode($context);
        expect($flat)->not->toContain('app-secret')->not->toContain('sha256=')->not->toContain('491701234567');

        return $extra === null || $extra($context);
    })->once();
}

it('logs missing_signature when the header is absent', function (): void {
    Log::spy();

    test()->call('POST', '/webhooks/meta/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')->assertStatus(401);

    expectDroppedLog('missing_signature');
});

it('logs invalid_signature without the signature or secret', function (): void {
    Log::spy();

    webhookPost('{}', 'sha256=deadbeef')->assertStatus(401);

    expectDroppedLog('invalid_signature');
});

it('logs malformed_json and still answers 200', function (): void {
    Log::spy();

    webhookPost('not json')->assertOk();

    expectDroppedLog('malformed_json');
});

it('logs wrong_object', function (): void {
    Log::spy();

    webhookPost((string) json_encode(['object' => 'page', 'entry' => []]))->assertOk();

    expectDroppedLog('wrong_object');
});

it('logs phone_number_id_mismatch with the received id and only the last 4 of the configured id', function (): void {
    Log::spy();

    $body = webhookBody(['messages' => [['from' => '491701234567', 'id' => 'wamid.X', 'type' => 'text', 'text' => ['body' => 'secret text']]]], '999000111222');
    webhookPost($body)->assertOk();

    expectDroppedLog('phone_number_id_mismatch', function (array $context): bool {
        expect($context['received_phone_number_id'])->toBe('999000111222')
            ->and($context['configured_phone_number_id_last4'])->toBe('6017')
            ->and((string) json_encode($context))->not->toContain(WEBHOOK_PHONE_NUMBER_ID)->not->toContain('secret text');

        return true;
    });
});

it('logs empty_status_id without the recipient number', function (): void {
    Log::spy();

    webhookPost(webhookBody(['statuses' => [['id' => '', 'status' => 'delivered', 'recipient_id' => '491701234567']]]))->assertOk();

    expectDroppedLog('empty_status_id');
});

it('logs one info line when a valid payload yields nothing extractable', function (): void {
    Log::spy();

    webhookPost(webhookBody(['statuses' => []]))->assertOk();

    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context = []): bool => $message === 'meta_whatsapp_webhook.accepted_empty')->once();
    Log::shouldNotHaveReceived('warning');
});
