<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

use App\Domains\Patients\Enums\BloodType;
use App\Domains\Patients\Support\NationalityHelper;
use App\Domains\Users\Support\PersonNameRules;
use App\Domains\Users\Support\PhoneNumberRules;
use Illuminate\Validation\Rule;

final class AdminPatientIdentityRules
{
    /**
     * @return array<string, mixed>
     */
    public static function api(): array
    {
        return self::rules(
            firstName: 'first_name',
            lastName: 'last_name',
            middleName: 'middle_name',
            dateOfBirth: 'date_of_birth',
            gender: 'gender',
            email: 'email',
            phone: 'phone',
            nationality: 'nationality',
            bloodType: 'blood_type',
            address: 'address',
            password: 'password',
            passwordConfirmation: 'password_confirmation',
        );
    }

    /**
     * @return array<string, string>
     */
    public static function apiMessages(): array
    {
        return self::messages(
            firstName: 'first_name',
            lastName: 'last_name',
            middleName: 'middle_name',
            phone: 'phone',
            password: 'password',
            passwordConfirmation: 'password_confirmation',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function livewire(): array
    {
        return self::rules(
            firstName: 'editFirstName',
            lastName: 'editLastName',
            middleName: 'editMiddleName',
            dateOfBirth: 'editDob',
            gender: 'editGender',
            email: 'editEmail',
            phone: 'editPhone',
            nationality: 'editNationality',
            bloodType: 'editBloodType',
            address: 'editAddress',
            password: 'editPassword',
            passwordConfirmation: 'editPasswordConfirmation',
        );
    }

    /**
     * @return array<string, string>
     */
    public static function livewireMessages(): array
    {
        return self::messages(
            firstName: 'editFirstName',
            lastName: 'editLastName',
            middleName: 'editMiddleName',
            phone: 'editPhone',
            password: 'editPassword',
            passwordConfirmation: 'editPasswordConfirmation',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function rules(
        string $firstName,
        string $lastName,
        string $middleName,
        string $dateOfBirth,
        string $gender,
        string $email,
        string $phone,
        string $nationality,
        string $bloodType,
        string $address,
        string $password,
        string $passwordConfirmation,
    ): array {
        return [
            $firstName => PersonNameRules::required(),
            $lastName => PersonNameRules::required(),
            $middleName => PersonNameRules::optional(),
            $dateOfBirth => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            $gender => ['nullable', 'in:male,female'],
            $email => ['nullable', 'email', 'max:255'],
            $phone => PhoneNumberRules::optional(),
            $nationality => ['nullable', 'string', NationalityHelper::validationRule()],
            $bloodType => ['nullable', 'string', Rule::in(BloodType::values())],
            $address => ['nullable', 'string', 'max:500'],
            $password => ['nullable', 'string', 'min:8'],
            $passwordConfirmation => ['nullable', 'string', 'same:'.$password, 'required_with:'.$password],
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function messages(
        string $firstName,
        string $lastName,
        string $middleName,
        string $phone,
        string $password,
        string $passwordConfirmation,
    ): array {
        $first = PersonNameRules::messages('First name');
        $last = PersonNameRules::messages('Last name');
        $middle = PersonNameRules::messages('Middle name');

        return [
            $firstName.'.regex' => $first['regex'],
            $lastName.'.regex' => $last['regex'],
            $middleName.'.regex' => $middle['regex'],
            $phone.'.regex' => PhoneNumberRules::invalidMessage(),
            $password.'.min' => 'Password must be at least 8 characters.',
            $passwordConfirmation.'.same' => 'Password confirmation does not match.',
            $passwordConfirmation.'.required_with' => 'Please confirm the new password.',
        ];
    }
}
