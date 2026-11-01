<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Requests;

use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use Closure;

final class SubscriptionDurationRules
{
    public static function rejectInvalidToken(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            $raw = is_int($value) || is_float($value)
                ? (string) (int) $value
                : trim((string) $value);

            if (preg_match('/^d:([1-9]\d{0,3})$/', $raw, $matches) === 1) {
                $days = (int) $matches[1];

                if ($days < 1 || $days > 1000) {
                    $fail('Invalid duration selected.');
                }

                return;
            }

            if (preg_match('/^c:(\d{1,2})$/', $raw, $matches) === 1) {
                if (! SubscriptionPlanPricing::isValidCustomMonths((int) $matches[1])) {
                    $fail('Custom duration must be between 1 and 12 months.');
                }

                return;
            }

            if (! in_array($raw, ['1', '12'], true)) {
                $fail('Invalid duration selected.');
            }
        };
    }
}
