<?php

declare(strict_types=1);

namespace App\Domains\Finance\Requests;

use Illuminate\Validation\Rule;

/**
 * A therapist's own income / expense category (physio settings, Categories tab).
 */
final class TransactionCategoryRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function store(): array
    {
        return [
            ...self::update(),
            'type' => ['required', 'string', Rule::in(['income', 'expense'])],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function update(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'name.required' => 'Category name is required.',
            'type.required' => 'Please select a category type.',
        ];
    }
}
