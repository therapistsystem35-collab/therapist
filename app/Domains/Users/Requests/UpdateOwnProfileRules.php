<?php

declare(strict_types=1);

namespace App\Domains\Users\Requests;

use App\Domains\Users\Support\PhoneNumberRules;
use Illuminate\Validation\Rule;

/**
 * A signed-in user's own name and contact details (physio settings, Profile tab). `phone` is
 * normalised to E.164 before it is validated.
 */
final class UpdateOwnProfileRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(int $userId): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'phone' => array_merge(PhoneNumberRules::required(), ['max:20', Rule::unique('users', 'phone')->ignore($userId)]),
            'gender' => ['required', 'string', Rule::in(['male', 'female'])],
        ];
    }
}
