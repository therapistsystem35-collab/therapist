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
        return [
            'required' => "{$label} is required.",
            'min' => "{$label} must be at least 1 character.",
            'max' => "{$label} must not exceed 100 characters.",
            'regex' => "{$label} must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.",
        ];
    }
}
