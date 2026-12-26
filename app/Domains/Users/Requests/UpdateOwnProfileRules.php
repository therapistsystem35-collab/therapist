<?php

declare(strict_types=1);

namespace App\Domains\Users\Requests;

use App\Domains\Users\Enums\Gender;
use App\Domains\Users\Support\PersonNameRules;
use App\Domains\Users\Support\PhoneNumberRules;
use App\Domains\Users\Support\UserCredentialGuard;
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
            'first_name' => PersonNameRules::required(),
            'middle_name' => PersonNameRules::optional(),
            'last_name' => PersonNameRules::required(),
            'email' => ['required', 'email', 'max:255', UserCredentialGuard::uniqueEmailRule($userId)],
            'phone' => array_merge(PhoneNumberRules::required(), ['max:20', UserCredentialGuard::uniquePhoneRule($userId)]),
            'gender' => ['required', 'string', Rule::in(Gender::values())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        $messages = [];

        foreach (['first_name' => 'First name', 'middle_name' => 'Middle name', 'last_name' => 'Last name'] as $field => $label) {
            $messages[$field.'.regex'] = PersonNameRules::messages($label)['regex'];
        }

        return $messages;
    }
}
