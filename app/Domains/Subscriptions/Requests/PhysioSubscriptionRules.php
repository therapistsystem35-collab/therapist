<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Requests;

use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;

/**
 * The physio subscription page: the history filters and the plan checkout (`plan_id` is an EncryptedId).
 */
final class PhysioSubscriptionRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function historyRules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'order' => ['sometimes', 'string', 'in:newest,oldest'],
            'date' => ['sometimes', 'string', 'max:32'],
            'record_type' => ['sometimes', 'string', 'in:all,subscriptions,validity_days'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function subscribeRules(): array
    {
        return [
            'plan_id' => ['required', 'string'],
            'duration_months' => ['required', 'integer', 'in:'.implode(',', SubscriptionPlanPricing::billingPeriodMonths())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function subscribeMessages(): array
    {
        return [
            'plan_id.required' => 'The plan field is required.',
            'duration_months.required' => 'The billing period field is required.',
            'duration_months.in' => 'The selected billing period is invalid.',
        ];
    }
}
