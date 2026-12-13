<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Mail\SubscriptionReceiptMail;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Services\PaymentReceiptService;
use App\Domains\Subscriptions\Whish\Services\WhishCheckoutService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/../../Support/subscription-payment-helpers.php';

beforeEach(function (): void {
    Http::preventStrayRequests();
    Mail::fake();
    config([
        'services.whish.enabled' => true,
        'services.whish.base_url' => 'https://whish.test/api',
        'services.whish.channel' => 'test-channel',
        'services.whish.secret' => 'test-secret',
        'services.whish.website_url' => 'https://theralink.cloud/home',
        'services.whish.currency' => 'USD',
    ]);
    $this->travelTo('2026-07-04 12:00:00');
});

function confirmPayment(string $externalId = 'tl_r', ?string $locale = null, string $status = 'success'): array
{
    $statuses = [$externalId => $status];
    fakeWhish($statuses);
    [$user, $profile, $plan] = payingTherapist(locale: $locale);
    pendingIntent($user, $plan, $externalId);
    app(WhishCheckoutService::class)->recheckPendingSubscriptions();

    return [$user, $profile, $plan];
}

function receiptUrl(Payment $payment): string
{
    return '/api/physio/subscription/payments/'.EncryptedId::encode((int) $payment->id).'/receipt';
}

it('confirms a payment once, in the app and by email, however often it is re-checked', function (): void {
    [$user] = confirmPayment();
    app(WhishCheckoutService::class)->recheckPendingSubscriptions();
    app(WhishCheckoutService::class)->handleSuccessCallback('tl_r');
    app(WhishCheckoutService::class)->resendUnsentConfirmations();

    $notices = noticesFor($user)->where('title', 'Payment confirmed');

    expect($notices)->toHaveCount(1)
        ->and($notices->first()->message)->toContain('tl_r')->toContain('Aug 8, 2026');
    Mail::assertQueuedCount(1);
    Mail::assertQueued(SubscriptionReceiptMail::class, fn (SubscriptionReceiptMail $mail): bool => $mail->hasTo($user->email));
});

it('confirms nothing while the payment is not confirmed', function (): void {
    [$user] = confirmPayment(status: 'pending');

    expect(noticesFor($user))->toHaveCount(0);
    Mail::assertNothingQueued();
});

it('puts every receipt fact on the receipt, in the language asked for', function (string $locale, string $newEnd): void {
    confirmPayment();
    $payment = Payment::query()->where('transaction_id', 'tl_r')->firstOrFail();

    $props = app(PaymentReceiptService::class)->props($payment, $locale);

    expect($props['amount'])->toBe('25.00 USD')
        ->and($props['months'])->toBe($locale === 'ar' ? 'شهر واحد' : '1 month')
        ->and($props['planName'])->not->toBe('')
        ->and($props['reference'])->toBe('tl_r')
        ->and($props['paidOn'])->toContain('2026')
        ->and($props['oldEndDate'])->toContain('9')
        ->and($props['newEndDate'])->toBe($newEnd);
})->with([
    'English' => ['en', 'Aug 8, 2026'],
    'Arabic' => ['ar', '8 أغسطس 2026'],
]);

it('attaches the receipt PDF to the email', function (): void {
    [$user] = confirmPayment();
    $payment = Payment::query()->where('transaction_id', 'tl_r')->firstOrFail();

    $mail = new SubscriptionReceiptMail((int) $payment->id, 'en');
    $attachments = $mail->attachments();

    expect($attachments)->toHaveCount(1)
        ->and($attachments[0]->as)->toBe('receipt-'.$payment->invoice_number.'.pdf');
});

it('lets the owner download the receipt, also when read only', function (): void {
    [$user, $profile] = confirmPayment();
    $payment = Payment::query()->where('transaction_id', 'tl_r')->firstOrFail();

    $this->actingAs($user)->get(receiptUrl($payment))->assertOk()->assertHeader('content-type', 'application/pdf');

    $this->travelTo('2027-01-01');
    $this->actingAs($user->refresh())->get(receiptUrl($payment))->assertOk();
});

it('never shows a receipt to another therapist, a guest or for an unpaid row', function (): void {
    confirmPayment();
    $payment = Payment::query()->where('transaction_id', 'tl_r')->firstOrFail();
    [$other] = payingTherapist();

    $this->get(receiptUrl($payment))->assertRedirect();
    $this->actingAs($other)->getJson(receiptUrl($payment))->assertNotFound();
    $this->actingAs($other)->getJson('/api/physio/subscription/payments/1/receipt')->assertNotFound();

    $payment->forceFill(['status' => 'failed'])->save();
    $this->actingAs($payment->subscription->therapist)->getJson(receiptUrl($payment))->assertNotFound();
});

it('keeps the payment when the email cannot be queued, and sends it on the next run', function (): void {
    $fake = Mail::getFacadeRoot();
    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('queue down'));

    [$user, $profile] = confirmPayment();
    expect(endsAt($profile))->toBe('2026-08-08 12:00:00');

    Mail::swap($fake);
    app(WhishCheckoutService::class)->resendUnsentConfirmations();
    app(WhishCheckoutService::class)->resendUnsentConfirmations();

    Mail::assertQueuedCount(1);
    expect(noticesFor($user)->where('title', 'Payment confirmed'))->toHaveCount(1);
});

it('lists a receipt link on the paid history row', function (): void {
    [$user] = confirmPayment();
    $payment = Payment::query()->where('transaction_id', 'tl_r')->firstOrFail();

    $rows = collect($this->actingAs($user)->getJson('/api/physio/subscription/history')->assertOk()->json('data.rows'));
    $url = $rows->pluck('receipt_url')->filter()->values();

    expect($url)->toHaveCount(1);
    $this->actingAs($user)->get($url[0])->assertOk();
});
