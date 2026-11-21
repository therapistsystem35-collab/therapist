<?php

declare(strict_types=1);

namespace App\Domains\Users\Support;

/**
 * Shared person-name format for first / middle / last name fields.
 *
 * Must start with a Unicode letter; digits are allowed after that
 * (middle or end). Spaces, apostrophes, hyphens, and periods remain allowed.
 */
final class PersonNameRules
{
    public const string PATTERN = '/^\p{L}[\p{L}\p{M}\p{N}\s\'\-.]*$/u';

    /**
     * @return list<string>
     */
    public static function required(): array
    {
        return ['required', 'string', 'min:1', 'max:100', 'regex:'.self::PATTERN];
    }

    /**
     * @return list<string>
     */
    public static function optional(): array
    {
        return ['nullable', 'string', 'max:100', 'regex:'.self::PATTERN];
    }

    /**
     * @return array{required: string, regex: string, max: string, min?: string}
     */
    public static function messages(string $label): array
    {
        $labelKey = [
            'First name' => 'first_name',
            'Middle name' => 'middle_name',
            'Last name' => 'last_name',
            'Guardian first name' => 'guardian_first_name',
            'Guardian last name' => 'guardian_last_name',
        ][$label] ?? null;
        $label = $labelKey !== null ? __('account.validation.labels.'.$labelKey) : $label;

        return [
            'required' => __('account.validation.name_required', ['label' => $label]),
            'min' => __('account.validation.name_min', ['label' => $label]),
            'max' => __('account.validation.name_max', ['label' => $label]),
            'regex' => __('account.validation.name_regex', ['label' => $label]),
        ];
    }
}
