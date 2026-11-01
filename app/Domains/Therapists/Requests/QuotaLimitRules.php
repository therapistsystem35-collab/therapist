<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Requests;

use App\Domains\Therapists\Enums\QuotaLimitType;
use Illuminate\Validation\Rule;

final class QuotaLimitRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(string $type, string $prefix = 'quotaLimitData'): array
    {
        $amount = ['required', 'integer', 'min:1', $type === QuotaLimitType::Storage->value ? 'max:102400' : 'max:1000'];

        return [
            self::key($prefix, 'type') => [
                'required',
                'string',
                Rule::in(array_map(
                    static fn (QuotaLimitType $case): string => $case->value,
                    QuotaLimitType::cases(),
                )),
            ],
            self::key($prefix, 'nb') => $amount,
            self::key($prefix, 'note') => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(string $prefix = 'quotaLimitData'): array
    {
        return [
            self::key($prefix, 'type.required') => 'Select a quota type.',
            self::key($prefix, 'type.in') => 'Invalid quota type selected.',
            self::key($prefix, 'nb.required') => 'Enter the amount to add.',
            self::key($prefix, 'nb.integer') => 'Amount must be a whole number.',
            self::key($prefix, 'nb.min') => 'Add at least 1.',
            self::key($prefix, 'nb.max') => 'Amount exceeds the allowed maximum for this type.',
            self::key($prefix, 'note.max') => 'Note must not exceed 500 characters.',
        ];
    }

    private static function key(string $prefix, string $field): string
    {
        return $prefix === '' ? $field : $prefix.'.'.$field;
    }
}
