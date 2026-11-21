<?php

declare(strict_types=1);

use App\Domains\Automation\Enums\WhatsAppDeferralReason;
use App\Domains\Automation\Enums\WhatsAppSendClass;
use App\Domains\Automation\Services\WhatsAppSendBudget;
use Carbon\Carbon;

require_once __DIR__.'/../../../Feature/Domains/Automation/Support/WhatsAppSafetyTestHelpers.php';

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::create(2026, 11, 2, 12, 0, 0, 'UTC'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function waBudget(): WhatsAppSendBudget
{
    return app(WhatsAppSendBudget::class);
}

function waRecipient(int $n): string
{
    return hash('sha256', 'recipient-'.$n);
}

it('defers the standard send past the second, minute and hour windows', function (string $window, string $configKey, WhatsAppDeferralReason $reason): void {
    config([
        'whatsapp.limits.per_second' => 1000,
        'whatsapp.limits.per_minute' => 1000,
        'whatsapp.limits.per_hour' => 1000,
        "whatsapp.limits.{$configKey}" => 10,
        'whatsapp.limits.urgent_reserve_percent' => 10,
    ]);

    for ($i = 0; $i < 9; $i++) {
        expect(waBudget()->acquire(WhatsAppSendClass::Standard, waRecipient($i))->allowed)->toBeTrue();
    }

    $decision = waBudget()->acquire(WhatsAppSendClass::Standard, waRecipient(99));

    expect($decision->allowed)->toBeFalse()
        ->and($decision->reason)->toBe($reason)
        ->and($decision->retryAfterSeconds)->toBeGreaterThanOrEqual(1);
})->with([
    'second' => ['second', 'per_second', WhatsAppDeferralReason::WindowSecond],
    'minute' => ['minute', 'per_minute', WhatsAppDeferralReason::WindowMinute],
    'hour' => ['hour', 'per_hour', WhatsAppDeferralReason::WindowHour],
]);

it('keeps the reserve for urgent sends once the standard share is used up', function (): void {
    config(['whatsapp.limits.per_second' => 10, 'whatsapp.limits.urgent_reserve_percent' => 10]);

    for ($i = 0; $i < 9; $i++) {
        waBudget()->acquire(WhatsAppSendClass::Standard, waRecipient($i));
    }

    expect(waBudget()->acquire(WhatsAppSendClass::Standard, waRecipient(50))->allowed)->toBeFalse()
        ->and(waBudget()->acquire(WhatsAppSendClass::Urgent, waRecipient(51))->allowed)->toBeTrue()
        ->and(waBudget()->acquire(WhatsAppSendClass::Urgent, waRecipient(52))->allowed)->toBeFalse();
});

it('allows a window again once it has passed', function (): void {
    config(['whatsapp.limits.per_second' => 2, 'whatsapp.limits.urgent_reserve_percent' => 0]);

    waBudget()->acquire(WhatsAppSendClass::Standard, waRecipient(1));
    waBudget()->acquire(WhatsAppSendClass::Standard, waRecipient(2));
    expect(waBudget()->acquire(WhatsAppSendClass::Standard, waRecipient(3))->allowed)->toBeFalse();

    Carbon::setTestNow(now()->addSeconds(2));

    expect(waBudget()->acquire(WhatsAppSendClass::Standard, waRecipient(3))->allowed)->toBeTrue();
});

it('spaces standard sends to one number by the gap and leaves other numbers alone', function (): void {
    expect(waBudget()->acquire(WhatsAppSendClass::Standard, waRecipient(1))->allowed)->toBeTrue();

    $again = waBudget()->acquire(WhatsAppSendClass::Standard, waRecipient(1));

    expect($again->allowed)->toBeFalse()
        ->and($again->reason)->toBe(WhatsAppDeferralReason::RecipientGap)
        ->and($again->retryAfterSeconds)->toBeLessThanOrEqual(10)
        ->and(waBudget()->acquire(WhatsAppSendClass::Standard, waRecipient(2))->allowed)->toBeTrue();

    Carbon::setTestNow(now()->addSeconds(11));

    expect(waBudget()->acquire(WhatsAppSendClass::Standard, waRecipient(1))->allowed)->toBeTrue();
});

it('caps standard sends to one number per 24 hours', function (): void {
    for ($i = 0; $i < 10; $i++) {
        expect(waBudget()->acquire(WhatsAppSendClass::Standard, waRecipient(1))->allowed)->toBeTrue();
        Carbon::setTestNow(now()->addSeconds(11));
    }

    $eleventh = waBudget()->acquire(WhatsAppSendClass::Standard, waRecipient(1));

    expect($eleventh->allowed)->toBeFalse()
        ->and($eleventh->reason)->toBe(WhatsAppDeferralReason::RecipientDaily);
});

it('never applies the per-number rules to urgent sends', function (): void {
    for ($i = 0; $i < 15; $i++) {
        expect(waBudget()->acquire(WhatsAppSendClass::Urgent, waRecipient(1))->allowed)->toBeTrue();
    }
});

it('holds standard sends during a cooldown and lets urgent ones through', function (): void {
    waBudget()->coolDown(30);

    $held = waBudget()->acquire(WhatsAppSendClass::Standard, waRecipient(1));

    expect($held->allowed)->toBeFalse()
        ->and($held->reason)->toBe(WhatsAppDeferralReason::Cooldown)
        ->and($held->retryAfterSeconds)->toBe(30)
        ->and(waBudget()->acquire(WhatsAppSendClass::Urgent, waRecipient(2))->allowed)->toBeTrue();

    waBudget()->coolDown(5);
    expect(waBudget()->acquire(WhatsAppSendClass::Standard, waRecipient(3))->retryAfterSeconds)->toBe(30);

    Carbon::setTestNow(now()->addSeconds(31));
    expect(waBudget()->acquire(WhatsAppSendClass::Standard, waRecipient(3))->allowed)->toBeTrue();
});

it('skips the per-number rules and the 24 hour count without a recipient (auto-reply)', function (): void {
    config(['whatsapp.daily_recipient_limit' => 20]);
    waSafetyFillRecipientWindow(20);

    expect(waBudget()->acquire(WhatsAppSendClass::Standard, null)->allowed)->toBeTrue()
        ->and(waBudget()->acquire(WhatsAppSendClass::Standard, null)->allowed)->toBeTrue();
});

it('does not count a deferred send against any window', function (): void {
    config(['whatsapp.limits.per_second' => 2, 'whatsapp.limits.urgent_reserve_percent' => 0]);

    waBudget()->acquire(WhatsAppSendClass::Standard, waRecipient(1));
    expect(waBudget()->acquire(WhatsAppSendClass::Standard, waRecipient(1))->reason)->toBe(WhatsAppDeferralReason::RecipientGap);

    // The gap deferral did not use the second slot.
    expect(waBudget()->acquire(WhatsAppSendClass::Standard, waRecipient(2))->allowed)->toBeTrue();
});
