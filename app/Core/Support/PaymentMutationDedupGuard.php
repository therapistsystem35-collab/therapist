<?php

declare(strict_types=1);

namespace App\Core\Support;

use App\Core\Support\Exceptions\DuplicatePaymentMutationException;
use Illuminate\Support\Facades\Cache;

final class PaymentMutationDedupGuard
{
    private const int LOCK_SECONDS = 15;

    /**
     * Reject duplicate payment mutations within a short window (double-click / Livewire retry).
     *
     * @throws DuplicatePaymentMutationException
     */
    public function guard(string $mutationType, int $actorId, string $targetKey, float $amount): void
    {
        $cacheKey = sprintf(
            'payment-mutation:%s:%d:%s:%s',
            $mutationType,
            $actorId,
            $targetKey,
            number_format(round($amount, 2), 2, '.', ''),
        );

        $lock = Cache::lock($cacheKey, self::LOCK_SECONDS);

        if (! $lock->get()) {
            throw new DuplicatePaymentMutationException(
                'This payment was already submitted. Please wait a moment before trying again.',
            );
        }
    }
}
