<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

/**
 * Platform (subscription, billing, Whish) amounts: "$50", "$49.50", or "$50 USD" with a currency.
 * Therapist income uses the Finance formatters instead.
 */
final class PlatformMoney
{
    public static function format(float|int|string|null $amount, ?string $currency = null): string
    {
        $value = round((float) $amount, 2);
        $label = '$'.($value === floor($value) ? number_format($value, 0) : number_format($value, 2));
        $code = strtoupper(trim((string) $currency));

        return $code !== '' ? $label.' '.$code : $label;
    }
}
