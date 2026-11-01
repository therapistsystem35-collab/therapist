<?php

declare(strict_types=1);

namespace App\Domains\Users\Requests;

use App\Domains\Users\Support\AdminUserFieldGuard;
use App\Domains\Users\Support\PersonNameRules;
use App\Domains\Users\Support\UserCredentialGuard;

/**
 * Edit-admin field rules. Same constraints and messages as Filament Admin\Pages\Admins::editRules().
 * A blank password keeps the current one.
 */
final class UpdateAdminUserRules
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(int $ignoreUserId): array
    {
        return [
            'first_name' => PersonNameRules::required(),
            'middle_name' => PersonNameRules::optional(),
            'last_name' => PersonNameRules::required(),
            'email' => [
                'required',
                'email:rfc',
                'max:255',
                UserCredentialGuard::uniqueEmailRule($ignoreUserId),
            ],
            'phone' => [
                'required',
                'string',
                'regex:'.AdminUserFieldGuard::E164_PATTERN,
                UserCredentialGuard::uniquePhoneRule($ignoreUserId),
            ],
            'password' => [
                'nullable',
                'string',
                'min:'.AdminUserFieldGuard::PASSWORD_MIN_LENGTH,
                'max:'.AdminUserFieldGuard::PASSWORD_MAX_LENGTH,
                'confirmed',
            ],
            'password_confirmation' => ['nullable', 'string', 'required_with:password'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'first_name.required' => PersonNameRules::messages('First name')['required'],
            'first_name.min' => PersonNameRules::messages('First name')['min'],
            'first_name.max' => PersonNameRules::messages('First name')['max'],
            'first_name.regex' => PersonNameRules::messages('First name')['regex'],
            'middle_name.max' => PersonNameRules::messages('Middle name')['max'],
            'middle_name.regex' => PersonNameRules::messages('Middle name')['regex'],
            'last_name.required' => PersonNameRules::messages('Last name')['required'],
            'last_name.min' => PersonNameRules::messages('Last name')['min'],
            'last_name.max' => PersonNameRules::messages('Last name')['max'],
            'last_name.regex' => PersonNameRules::messages('Last name')['regex'],
            'email.required' => 'Email is required.',
            'email.email' => 'Please enter a valid email address.',
            'email.unique' => 'This email is already registered.',
            'phone.required' => 'Phone number is required.',
            'phone.regex' => 'Phone number must be in E.164 format.',
            'phone.unique' => 'This phone number is already registered.',
            'password.min' => 'Password must be at least '.AdminUserFieldGuard::PASSWORD_MIN_LENGTH.' characters.',
            'password.max' => 'Password must not exceed '.AdminUserFieldGuard::PASSWORD_MAX_LENGTH.' characters.',
            'password.confirmed' => 'Password confirmation does not match.',
            'password_confirmation.required_with' => 'Please confirm the password.',
        ];
    }
}
