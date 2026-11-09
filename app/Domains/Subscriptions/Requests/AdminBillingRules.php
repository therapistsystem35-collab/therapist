<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Requests;

/**
 * Admin billing: the payments table query and the edit-amount form.
 */
final class AdminBillingRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function list(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:200'],
            'status' => ['sometimes', 'string', 'in:all,paid,failed,pending,overdue,refunded'],
            'plan' => ['sometimes', 'string'],
            'order' => ['sometimes', 'string', 'in:newest,oldest'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function amount(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function amountMessages(): array
    {
        return [
            'amount.required' => 'Enter a payment amount.',
            'amount.numeric' => 'Amount must be a number.',
            'amount.min' => 'Amount cannot be negative.',
            'amount.max' => 'Amount is too large.',
            'amount.decimal' => 'Amount can have at most two decimal places.',
        ];
    }
}
