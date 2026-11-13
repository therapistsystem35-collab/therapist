<?php

declare(strict_types=1);

namespace App\Domains\Finance\Requests;

use App\Core\Support\EncryptedId;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Physio income-statement Quick Entry / edit transaction form.
 */
final class TransactionRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function store(): array
    {
        return self::fields();
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function update(): array
    {
        return self::fields();
    }

    /**
     * @return array<string, list<mixed>>
     */
    private static function fields(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(['income', 'expense'])],
            'transaction_category_id' => ['required', 'string', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || EncryptedId::tryDecode($value) === null) {
                    $fail('Please select a category.');
                }
            }],
            'description' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'string', 'max:40'],
            'transaction_date' => ['required', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'type.required' => 'Please select a type.',
            'transaction_category_id.required' => 'Please select a category.',
            'amount.required' => 'Amount is required.',
            'transaction_date.required' => 'Date is required.',
        ];
    }
}
