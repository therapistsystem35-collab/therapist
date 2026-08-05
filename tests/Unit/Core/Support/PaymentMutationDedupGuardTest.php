<?php

declare(strict_types=1);

use App\Core\Support\Exceptions\DuplicatePaymentMutationException;
use App\Core\Support\PaymentMutationDedupGuard;
use Illuminate\Support\Facades\Cache;

it('rejects duplicate payment mutations within the dedup window', function (): void {
    Cache::flush();

    $guard = new PaymentMutationDedupGuard();

    $guard->guard('session-payment', 42, 'session-1', 25.50);

    expect(fn () => $guard->guard('session-payment', 42, 'session-1', 25.50))
        ->toThrow(DuplicatePaymentMutationException::class);
});

it('allows the same payment mutation after different actors or amounts', function (): void {
    Cache::flush();

    $guard = new PaymentMutationDedupGuard();

    $guard->guard('session-payment', 42, 'session-1', 25.50);

    expect(fn () => $guard->guard('session-payment', 43, 'session-1', 25.50))
        ->not->toThrow(DuplicatePaymentMutationException::class);
    expect(fn () => $guard->guard('session-payment', 42, 'session-1', 30.00))
        ->not->toThrow(DuplicatePaymentMutationException::class);
});
