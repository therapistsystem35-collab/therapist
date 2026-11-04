<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentLinkPurpose;
use App\Domains\Appointments\Enums\ReminderMessageStatus;
use App\Domains\Appointments\Models\AppointmentLinkClick;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentReminderMessageEvent;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentLinkCodeService;
use App\Domains\Automation\Actions\HandleInboundWhatsAppMessageAction;
use App\Domains\Automation\Actions\HandleWhatsAppAccountEventAction;
use App\Domains\Automation\Actions\ProcessWhatsAppButtonReplyAction;
use App\Domains\Automation\Actions\ProcessWhatsAppStatusAction;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Jobs\ProcessMetaWhatsAppWebhookJob;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

const LOG_PHONE_NUMBER_ID = '1448175831706017';

beforeEach(function (): void {
    config([
        'app.timezone' => 'Asia/Beirut',
        'services.whatsapp_provider' => 'meta',
        'services.meta_whatsapp.access_token' => 'test-token',
        'services.meta_whatsapp.phone_number_id' => LOG_PHONE_NUMBER_ID,
        'services.meta_whatsapp.app_secret' => 'app-secret',
    ]);
    Cache::flush();
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.AUTOREPLY']]])]);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function logReminderRow(string $wamid = 'wamid.REMINDER'): AppointmentReminderMessage
{
    return AppointmentReminderMessage::query()->create([
        'correlation_id' => (string) Str::uuid(),
        'source' => 'live',
        'template' => 'appointment_reminder',
        'wamid' => $wamid,
        'status' => ReminderMessageStatus::Sent,
        'occurred_at' => now(),
        'queued_at' => now(),
        'accepted_at' => now(),
    ]);
}

/**
 * @param  array<string, mixed>  $value
 */
function logWebhook(array $value): void
{
    $body = (string) json_encode([
        'object' => 'whatsapp_business_account',
        'entry' => [['id' => '1847330349596877', 'changes' => [['field' => 'messages', 'value' => ['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => LOG_PHONE_NUMBER_ID], ...$value]]]]],
    ]);

    test()->call('POST', '/webhooks/meta/whatsapp', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'app-secret'),
    ], $body)->assertOk();
}

/**
 * @return array<string, mixed>
 */
function logStatus(string $status, int $timestamp, array $extra = [], string $wamid = 'wamid.REMINDER'): array
{
    return [
        'id' => $wamid,
        'status' => $status,
        'timestamp' => (string) $timestamp,
        'recipient_id' => '96170111111',
        'pricing' => ['billable' => true, 'pricing_model' => 'PMP', 'category' => 'utility', 'type' => 'regular'],
        ...$extra,
    ];
}

it('keeps every Meta status on the timeline with its own timestamp, pricing and raw object without the number', function (): void {
    $message = logReminderRow();

    logWebhook(['statuses' => [logStatus('sent', 1_790_000_000), logStatus('delivered', 1_790_000_009)]]);
    logWebhook(['statuses' => [logStatus('read', 1_790_000_600)]]);

    $message->refresh();
    $events = $message->events()->whereIn('type', ['sent', 'delivered', 'read'])->orderBy('occurred_at')->get();

    expect($message->status)->toBe(ReminderMessageStatus::Read)
        ->and($message->sent_at->getTimestamp())->toBe(1_790_000_000)
        ->and($message->delivered_at->getTimestamp())->toBe(1_790_000_009)
        ->and($message->read_at->getTimestamp())->toBe(1_790_000_600)
        ->and($message->pricing_category)->toBe('utility')
        ->and($message->billable)->toBeTrue()
        ->and($events->pluck('type')->map->value->all())->toBe(['sent', 'delivered', 'read'])
        ->and($events[0]->raw['status'])->toBe('sent')
        ->and($events[0]->raw)->not->toHaveKey('recipient_id');

    $rawColumn = (string) DB::table('appointment_reminder_message_events')->where('id', $events[0]->id)->value('raw');
    expect($rawColumn)->not->toContain('utility');
});

it('keeps the real delivered time when read arrives first', function (): void {
    $message = logReminderRow();

    logWebhook(['statuses' => [logStatus('read', 1_790_000_600)]]);
    logWebhook(['statuses' => [logStatus('delivered', 1_790_000_009)]]);

    $message->refresh();

    expect($message->status)->toBe(ReminderMessageStatus::Read)
        ->and($message->delivered_at->getTimestamp())->toBe(1_790_000_009)
        ->and($message->read_at->getTimestamp())->toBe(1_790_000_600);
});

it('stays failed when a late delivered arrives, and keeps Meta’s error message and details', function (): void {
    $message = logReminderRow();

    logWebhook(['statuses' => [logStatus('failed', 1_790_000_005, ['errors' => [[
        'code' => 131026,
        'title' => 'Message undeliverable',
        'message' => 'Message undeliverable',
        'error_data' => ['details' => 'The recipient phone number is not a WhatsApp phone number.'],
    ]]])]]);
    logWebhook(['statuses' => [logStatus('delivered', 1_790_000_009)]]);

    $message->refresh();

    expect($message->status)->toBe(ReminderMessageStatus::Failed)
        ->and($message->error_code)->toBe('131026')
        ->and($message->error_title)->toBe('Message undeliverable')
        ->and($message->error_details)->toBe('The recipient phone number is not a WhatsApp phone number.')
        ->and($message->delivered_at)->not->toBeNull();
});

it('becomes failed when Meta reports a failure after read', function (): void {
    $message = logReminderRow();

    logWebhook(['statuses' => [logStatus('read', 1_790_000_600)]]);
    logWebhook(['statuses' => [logStatus('failed', 1_790_000_700, ['errors' => [['code' => 131000, 'title' => 'Something went wrong']]])]]);

    expect($message->refresh()->status)->toBe(ReminderMessageStatus::Failed)
        ->and($message->read_at)->not->toBeNull();
});

it('records a repeated webhook delivery once', function (): void {
    $message = logReminderRow();

    logWebhook(['statuses' => [logStatus('delivered', 1_790_000_009)]]);
    logWebhook(['statuses' => [logStatus('delivered', 1_790_000_009)]]);

    expect($message->events()->where('type', 'delivered')->count())->toBe(1);
});

it('records nothing again when the whole webhook job is retried', function (): void {
    $message = logReminderRow();
    $job = new ProcessMetaWhatsAppWebhookJob([
        ['id' => 'wamid.REMINDER', 'status' => 'sent', 'timestamp' => 1_790_000_000, 'error_code' => null, 'error_title' => null, 'raw' => ['status' => 'sent']],
    ], []);
    $run = static fn () => $job->handle(app(ProcessWhatsAppStatusAction::class), app(HandleInboundWhatsAppMessageAction::class), app(HandleWhatsAppAccountEventAction::class), app(ProcessWhatsAppButtonReplyAction::class));

    $run();
    $run();

    expect($message->events()->count())->toBe(1);
});

it('still runs a webhook job queued before the extra status fields existed', function (): void {
    $message = logReminderRow();
    $job = new ProcessMetaWhatsAppWebhookJob([
        ['id' => 'wamid.REMINDER', 'status' => 'delivered', 'timestamp' => 1_790_000_009, 'error_code' => null, 'error_title' => null],
    ], [['from' => '96170111111', 'id' => 'wamid.IN', 'type' => 'reaction']]);

    $job->handle(app(ProcessWhatsAppStatusAction::class), app(HandleInboundWhatsAppMessageAction::class), app(HandleWhatsAppAccountEventAction::class), app(ProcessWhatsAppButtonReplyAction::class));

    expect($message->refresh()->status)->toBe(ReminderMessageStatus::Delivered);
});

it('ignores statuses for messages that are not reminders, and unknown messages', function (): void {
    app(IOutboundMessageRepository::class)->recordAccepted('wamid.OTP', 'otp', null, null, 'accepted', 'meta');

    logWebhook(['statuses' => [logStatus('delivered', 1_790_000_009, wamid: 'wamid.OTP'), logStatus('delivered', 1_790_000_009, wamid: 'wamid.NOBODY')]]);

    expect(AppointmentReminderMessageEvent::query()->count())->toBe(0);
});

it('records a quick reply tap on a reminder and does not auto-reply to it', function (): void {
    $message = logReminderRow();

    logWebhook(['messages' => [[
        'from' => '96170111111',
        'id' => 'wamid.TAP',
        'timestamp' => '1790000900',
        'type' => 'button',
        'context' => ['from' => LOG_PHONE_NUMBER_ID, 'id' => 'wamid.REMINDER'],
        'button' => ['text' => 'Confirm', 'payload' => 'confirm'],
    ]]]);

    $tap = $message->events()->where('type', 'button_reply')->sole();

    expect($tap->button_text)->toBe('Confirm')
        ->and($tap->button_payload)->toBe('confirm')
        ->and($tap->occurred_at->getTimestamp())->toBe(1_790_000_900);
    Http::assertNothingSent();
});

it('records an interactive reply button the same way', function (): void {
    $message = logReminderRow();

    logWebhook(['messages' => [[
        'from' => '96170111111',
        'id' => 'wamid.TAP2',
        'type' => 'interactive',
        'context' => ['id' => 'wamid.REMINDER'],
        'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => 'reschedule', 'title' => 'Reschedule']],
    ]]]);

    expect($message->events()->where('type', 'button_reply')->sole()->button_text)->toBe('Reschedule');
    Http::assertNothingSent();
});

it('still auto-replies to a typed message', function (): void {
    logReminderRow();

    logWebhook(['messages' => [['from' => '96170111111', 'id' => 'wamid.TEXT', 'type' => 'text', 'text' => ['body' => 'hello']]]]);

    Http::assertSentCount(1);
    expect(AppointmentReminderMessageEvent::query()->where('type', 'button_reply')->count())->toBe(0);
});

// ─── Link clicks ────────────────────────────────────────────────────────────

/**
 * @return array{0: AppointmentSchedule, 1: string}
 */
function logLinkCode(AppointmentLinkPurpose $purpose = AppointmentLinkPurpose::Contact): array
{
    $therapist = User::factory()->therapist()->create(['phone' => null]);
    $patient = Patient::factory()->create(['therapist_id' => $therapist->id]);
    $appointment = AppointmentSchedule::factory()->create(['therapist_id' => $therapist->id, 'patient_id' => $patient->id, 'date' => now()->addDay()->toDateString()]);
    $location = TherapistLocation::factory()->create(['phone' => null]);

    return [$appointment, app(AppointmentLinkCodeService::class)->codeFor($appointment, $purpose, $location)];
}

it('logs one click per open of a link, folding a reload within 30 seconds', function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-11-04 10:00:00'));
    [$appointment, $code] = logLinkCode();

    $this->get('/contact/'.$code, ['User-Agent' => 'Mozilla/5.0 (iPhone)']);
    $this->get('/contact/'.$code.'?lang=ar', ['User-Agent' => 'Mozilla/5.0 (iPhone)']);
    Carbon::setTestNow(now()->addSeconds(31));
    $this->get('/contact/'.$code, ['User-Agent' => 'Mozilla/5.0 (iPhone)']);

    $clicks = AppointmentLinkClick::query()->where('appointment_schedule_id', $appointment->id)->get();

    expect($clicks)->toHaveCount(2)
        ->and($clicks[0]->purpose)->toBe(AppointmentLinkPurpose::Contact)
        ->and($clicks[0]->user_agent_class)->toBe('mobile')
        ->and($clicks[0]->ip_hash)->toHaveLength(64);
});

it('logs a map link that redirects straight away', function (): void {
    [$appointment, $code] = logLinkCode(AppointmentLinkPurpose::Map);

    $this->get('/map/'.$code);

    expect(AppointmentLinkClick::query()->where('appointment_schedule_id', $appointment->id)->where('purpose', 'map')->count())->toBe(1);
});

it('logs nothing for an unknown code', function (): void {
    $this->get('/contact/'.str_repeat('a', 22))->assertNotFound();

    expect(AppointmentLinkClick::query()->count())->toBe(0);
});

it('marks a link preview fetcher as a bot', function (): void {
    [, $code] = logLinkCode();

    $this->get('/contact/'.$code, ['User-Agent' => 'WhatsApp/2.23.20.0 A']);

    expect(AppointmentLinkClick::query()->sole()->user_agent_class)->toBe('bot');
});

it('keeps clicks after the link codes are pruned', function (): void {
    [$appointment, $code] = logLinkCode();
    $this->get('/contact/'.$code);

    Carbon::setTestNow(now()->addDays(30));
    $this->artisan('theralink:prune-appointment-link-codes')->assertSuccessful();

    expect(DB::table('appointment_link_codes')->where('appointment_schedule_id', $appointment->id)->count())->toBe(0)
        ->and(AppointmentLinkClick::query()->where('appointment_schedule_id', $appointment->id)->count())->toBe(1);
});
