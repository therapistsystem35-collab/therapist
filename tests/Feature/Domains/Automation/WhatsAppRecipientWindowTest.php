<?php

declare(strict_types=1);

use App\Domains\Automation\Enums\WhatsAppDeferralReason;
use App\Domains\Automation\Enums\WhatsAppSendClass;
use App\Domains\Automation\Interface\Repositories\IWhatsAppRecipientWindow;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Automation\Services\WhatsAppSendBudget;
use App\Domains\Automation\Support\WhatsAppRecipientHash;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Users\Models\User;
use Carbon\Carbon;

require_once __DIR__.'/Support/WhatsAppSafetyTestHelpers.php';

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::create(2026, 11, 2, 12, 0, 0, 'UTC'));
    $this->admin = User::factory()->admin()->create();
    config(['whatsapp.daily_recipient_limit' => 100]);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function windowAlerts(SystemNotificationType $type): int
{
    return Notification::query()->where('type', $type->value)->count();
}

it('counts distinct numbers in the last 24 hours, leaving out failed sends, auto-replies and older rows', function (): void {
    $hashes = waSafetyFillRecipientWindow(3);
    waSafetyFillRecipientWindow(1, now()->subHours(25));

    // The same number twice counts once.
    OutboundMessage::query()->create(['provider' => 'meta', 'template_key' => 'otp', 'recipient_hash' => $hashes[0], 'status' => OutboundMessage::STATUS_SENT]);
    OutboundMessage::query()->create(['provider' => 'meta', 'template_key' => 'otp', 'recipient_hash' => hash('sha256', 'failed'), 'status' => OutboundMessage::STATUS_FAILED]);
    OutboundMessage::query()->create(['provider' => 'meta', 'template_key' => 'auto_reply', 'recipient_hash' => null, 'status' => OutboundMessage::STATUS_SENT]);

    $window = app(IWhatsAppRecipientWindow::class);

    expect($window->count())->toBe(3)
        ->and($window->contains($hashes[1]))->toBeTrue()
        ->and($window->contains(hash('sha256', 'failed')))->toBeFalse()
        ->and($window->oldestAt()?->toDateTimeString())->toBe(now()->toDateTimeString());
});

it('alerts the admin once at 80% and pauses nothing', function (): void {
    waSafetyFillRecipientWindow(80);
    $budget = app(WhatsAppSendBudget::class);

    expect($budget->acquire(WhatsAppSendClass::Standard, hash('sha256', 'new-1'))->allowed)->toBeTrue()
        ->and($budget->acquire(WhatsAppSendClass::Standard, hash('sha256', 'new-2'))->allowed)->toBeTrue()
        ->and(windowAlerts(SystemNotificationType::WHATSAPP_RECIPIENTS_80))->toBe(1)
        ->and(windowAlerts(SystemNotificationType::WHATSAPP_RECIPIENTS_95))->toBe(0);

    $alert = Notification::query()->where('type', SystemNotificationType::WHATSAPP_RECIPIENTS_80->value)->sole();
    expect((int) $alert->user_id)->toBe((int) $this->admin->id)
        ->and($alert->message)->toContain('80 of 100')
        ->and($alert->message)->not->toMatch('/\+?961/');
});

it('at 95% defers standard sends to new numbers only, and urgent sends still go out and are counted', function (): void {
    $hashes = waSafetyFillRecipientWindow(95);
    $budget = app(WhatsAppSendBudget::class);

    $new = $budget->acquire(WhatsAppSendClass::Standard, hash('sha256', 'new-number'));

    expect($new->allowed)->toBeFalse()
        ->and($new->reason)->toBe(WhatsAppDeferralReason::RecipientsPause)
        ->and($new->retryAfterSeconds)->toBe(900)
        ->and($budget->acquire(WhatsAppSendClass::Standard, $hashes[3])->allowed)->toBeTrue()
        ->and($budget->acquire(WhatsAppSendClass::Urgent, hash('sha256', 'new-otp-number'))->allowed)->toBeTrue()
        ->and(windowAlerts(SystemNotificationType::WHATSAPP_RECIPIENTS_95))->toBe(1);

    $budget->acquire(WhatsAppSendClass::Standard, hash('sha256', 'another-new'));
    expect(windowAlerts(SystemNotificationType::WHATSAPP_RECIPIENTS_95))->toBe(1);
});

it('retries a paused send when the oldest counted send leaves the window', function (): void {
    waSafetyFillRecipientWindow(95, now()->subHours(23)->subMinutes(55));

    $decision = app(WhatsAppSendBudget::class)->acquire(WhatsAppSendClass::Standard, hash('sha256', 'new'));

    expect($decision->reason)->toBe(WhatsAppDeferralReason::RecipientsPause)
        ->and($decision->retryAfterSeconds)->toBe(300);
});

it('uses the lower of config and the limit Meta reported', function (): void {
    $budget = app(WhatsAppSendBudget::class);
    expect($budget->dailyRecipientLimit())->toBe(100);

    app(AdminSettingService::class)->recordWhatsAppMessagingLimit(40);
    expect($budget->dailyRecipientLimit())->toBe(40);

    app(AdminSettingService::class)->recordWhatsAppMessagingLimit(10_000);
    expect($budget->dailyRecipientLimit())->toBe(100);

    app(AdminSettingService::class)->recordWhatsAppMessagingLimit(null);
    expect($budget->dailyRecipientLimit())->toBe(100);
});

it('pauses at 95% of a lower limit Meta reported', function (): void {
    app(AdminSettingService::class)->recordWhatsAppMessagingLimit(20);
    waSafetyFillRecipientWindow(19);

    expect(app(WhatsAppSendBudget::class)->acquire(WhatsAppSendClass::Standard, WhatsAppRecipientHash::fromE164('+96176000000'))->reason)
        ->toBe(WhatsAppDeferralReason::RecipientsPause);
});
