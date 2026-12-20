<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\History;

use Closure;

/**
 * Names why the end date is being changed, for the history row the observer writes.
 * A change made outside `because()` is recorded as `unspecified`, which the money check reports.
 */
final class EndDateChangeReason
{
    public const string WHISH_PAYMENT = 'whish_payment';

    public const string DEMO_PAYMENT = 'demo_payment';

    public const string ADMIN_PLAN = 'admin_plan';

    public const string ADMIN_DAYS = 'admin_days';

    public const string ADMIN_NEW_THERAPIST = 'admin_new_therapist';

    public const string UNSPECIFIED = 'unspecified';

    /** @var array{reason: string, payment_id: int|null, whish_payment_intent_id: int|null}|null */
    private static ?array $current = null;

    /**
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    public static function because(string $reason, Closure $change, ?int $paymentId = null, ?int $intentId = null): mixed
    {
        $previous = self::$current;
        self::$current = ['reason' => $reason, 'payment_id' => $paymentId, 'whish_payment_intent_id' => $intentId];

        try {
            return $change();
        } finally {
            self::$current = $previous;
        }
    }

    /** @return array{reason: string, payment_id: int|null, whish_payment_intent_id: int|null} */
    public static function current(): array
    {
        return self::$current ?? ['reason' => self::UNSPECIFIED, 'payment_id' => null, 'whish_payment_intent_id' => null];
    }
}
