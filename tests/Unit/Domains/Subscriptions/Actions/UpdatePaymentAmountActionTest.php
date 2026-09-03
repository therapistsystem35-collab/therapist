<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Actions\UpdatePaymentAmountAction;
use App\Domains\Subscriptions\DTO\UpdatePaymentAmountData;
use App\Domains\Subscriptions\Events\PaymentAmountUpdated;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Services\AdminBillingService;
use Illuminate\Support\Facades\Event;

it('updates a payment amount and dispatches PaymentAmountUpdated', function (): void {
    Event::fake([PaymentAmountUpdated::class]);

    $payment = Payment::factory()->paid()->create([
        'amount' => 99.00,
        'currency' => 'USD',
        'paid_at' => now(),
    ]);

    $updated = app(UpdatePaymentAmountAction::class)->execute(new UpdatePaymentAmountData(
        paymentId: (int) $payment->id,
        amount: 150.50,
    ));

    expect((float) $updated->amount)->toBe(150.5);

    Event::assertDispatched(PaymentAmountUpdated::class, function (PaymentAmountUpdated $event) use ($payment): bool {
        return $event->paymentId === (int) $payment->id
            && $event->previousAmount === 99.0
            && $event->currentAmount === 150.5
            && $event->currency === 'USD';
    });
});

it('does not dispatch PaymentAmountUpdated when the rounded amount is unchanged', function (): void {
    Event::fake([PaymentAmountUpdated::class]);

    $payment = Payment::factory()->paid()->create([
        'amount' => 99.00,
    ]);

    $updated = app(UpdatePaymentAmountAction::class)->execute(new UpdatePaymentAmountData(
        paymentId: (int) $payment->id,
        amount: 99.00,
    ));

    expect((float) $updated->amount)->toBe(99.0);

    Event::assertNotDispatched(PaymentAmountUpdated::class);
});

it('busts admin billing stats cache when the payment amount changes', function (): void {
    $payment = Payment::factory()->paid()->create([
        'amount' => 40.00,
        'paid_at' => now(),
    ]);

    cache()->put(AdminBillingService::STATS_GLOBAL_CACHE_KEY, [
        'total_paid' => 1.0,
        'paid_count' => 1,
        'failed_count' => 0,
        'outstanding_count' => 0,
    ], 60);

    app(UpdatePaymentAmountAction::class)->execute(new UpdatePaymentAmountData(
        paymentId: (int) $payment->id,
        amount: 55.00,
    ));

    expect(cache()->has(AdminBillingService::STATS_GLOBAL_CACHE_KEY))->toBeFalse();
});
