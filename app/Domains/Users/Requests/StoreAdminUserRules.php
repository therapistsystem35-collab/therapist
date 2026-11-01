<?php

declare(strict_types=1);

namespace App\Domains\Users\Requests;

use App\Domains\Users\Support\AdminUserFieldGuard;
use App\Domains\Users\Support\PersonNameRules;
use App\Domains\Users\Support\UserCredentialGuard;

/**
 * Create-admin field rules. Same constraints and messages as Filament Admin\Pages\Admins::createRules().
 */
final class StoreAdminUserRules
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'first_name' => PersonNameRules::required(),
            'middle_name' => PersonNameRules::optional(),
            'last_name' => PersonNameRules::required(),
            'email' => ['required', 'email:rfc', 'max:255', UserCredentialGuard::uniqueEmailRule()],
            'phone' => [
                'required',
                'string',
                'regex:'.AdminUserFieldGuard::E164_PATTERN,
                UserCredentialGuard::uniquePhoneRule(),
            ],
            'password' => [
                'required',
                'string',
                'min:'.AdminUserFieldGuard::PASSWORD_MIN_LENGTH,
                'max:'.AdminUserFieldGuard::PASSWORD_MAX_LENGTH,
                'confirmed',
            ],
            'password_confirmation' => ['required', 'string'],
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
            'password.required' => 'Password is required.',
            'password.min' => 'Password must be at least '.AdminUserFieldGuard::PASSWORD_MIN_LENGTH.' characters.',
            'password.max' => 'Password must not exceed '.AdminUserFieldGuard::PASSWORD_MAX_LENGTH.' characters.',
            'password.confirmed' => 'Password confirmation does not match.',
            'password_confirmation.required' => 'Please confirm the password.',
        ];
    }
}
