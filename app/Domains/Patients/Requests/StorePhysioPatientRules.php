<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

use App\Domains\Patients\Support\PatientPracticeSettingGuard;
use App\Domains\Users\Enums\Gender;
use App\Domains\Users\Support\PersonNameRules;
use App\Domains\Users\Support\PhoneNumberRules;
use App\Domains\Users\Support\UserCredentialGuard;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Rule bag for Admin / Physio "Add Patient" modals (not an HTTP FormRequest).
 *
 * The physio and admin APIs send the same field names.
 * Panel differences are parameters — not copy-pasted rule arrays.
 */
final class StorePhysioPatientRules
{
    /** @var list<string> */
    public const GUARDIAN_RELATIONSHIPS = [
        'mother',
        'father',
        'son',
        'daughter',
        'legal guardian',
        'grandparent',
        'sibling',
        'other',
    ];

    /**
     * @param  list<string>  $guardianRelationships
     * @return array<string, mixed>
     */
    public static function rules(
        bool $linkingExistingUser = false,
        bool $requireDobGender = true,
        bool $phoneRequired = true,
        bool $withGuardian = false,
        bool $withPassword = false,
        bool $withPracticeFlags = false,
        bool $requirePracticeSelection = false,
        bool $isClinicPatient = false,
        bool $isPrivatePatient = false,
        array $guardianRelationships = self::GUARDIAN_RELATIONSHIPS,
        bool $guardianRequired = true,
        bool $passwordConfirmed = true,
    ): array {
        $emailRules = ['nullable', 'email', 'max:255'];

        if (! $linkingExistingUser) {
            $emailRules[] = UserCredentialGuard::uniqueEmailRule();
        }

        $rules = [
            'phone' => $phoneRequired
                ? PhoneNumberRules::required()
                : PhoneNumberRules::optional(),
            'first_name' => PersonNameRules::required(),
            'last_name' => PersonNameRules::required(),
            'middle_name' => PersonNameRules::optional(),
            'date_of_birth' => [$requireDobGender ? 'required' : 'nullable', 'date', 'before:today', 'after:1900-01-01'],
            'gender' => [$requireDobGender ? 'required' : 'nullable', 'string', Rule::in(Gender::values())],
            'email' => $emailRules,
        ];

        if ($withPassword) {
            $rules['password'] = ['nullable', 'string', 'min:8', ...($passwordConfirmed ? ['confirmed'] : [])];
        }

        if ($withPracticeFlags) {
            $rules['is_clinic_patient'] = ['boolean'];
            $rules['is_private_patient'] = $requirePracticeSelection
                ? [
                    'boolean',
                    static function (string $attribute, mixed $value, Closure $fail) use ($isClinicPatient, $isPrivatePatient): void {
                        if (! PatientPracticeSettingGuard::hasAny($isClinicPatient, $isPrivatePatient)) {
                            $fail(PatientPracticeSettingGuard::requiredMessage());
                        }
                    },
                ]
                : ['boolean'];
        }

        if ($withGuardian) {
            $rules['guardian_first_name'] = $guardianRequired ? PersonNameRules::required() : PersonNameRules::optional();
            $rules['guardian_last_name'] = $guardianRequired ? PersonNameRules::required() : PersonNameRules::optional();
            $rules['guardian_phone'] = $guardianRequired ? PhoneNumberRules::required() : PhoneNumberRules::optional();
            $rules['guardian_relationship'] = [
                $guardianRequired ? 'required' : 'nullable',
                'string',
                Rule::in($guardianRelationships),
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        $nameRegex = static fn (string $label): string => PersonNameRules::messages($label)['regex'];

        return [
            'phone.required' => 'Phone number is required.',
            'phone.regex' => PhoneNumberRules::invalidMessage(),
            'first_name.required' => 'First name is required.',
            'first_name.regex' => $nameRegex('First name'),
            'last_name.required' => 'Last name is required.',
            'last_name.regex' => $nameRegex('Last name'),
            'middle_name.regex' => $nameRegex('Middle name'),
            'date_of_birth.required' => 'Date of birth is required.',
            'date_of_birth.before' => 'Date of birth must be in the past.',
            'date_of_birth.after' => 'Date of birth must be after 1900-01-01.',
            'gender.required' => 'Gender is required.',
            'gender.in' => 'Gender must be either male or female.',
            'email.email' => 'Please enter a valid email address.',
            'email.unique' => 'This email address is already registered.',
            'guardian_first_name.required' => 'Guardian first name is required.',
            'guardian_first_name.regex' => $nameRegex('Guardian first name'),
            'guardian_last_name.required' => 'Guardian last name is required.',
            'guardian_last_name.regex' => $nameRegex('Guardian last name'),
            'guardian_phone.required' => 'Guardian phone is required.',
            'guardian_phone.regex' => PhoneNumberRules::invalidMessage(),
            'guardian_relationship.required' => 'Guardian relationship is required.',
            'guardian_relationship.in' => 'Please select a valid guardian relationship.',
            'password.min' => 'Password must be at least 8 characters.',
            'password.confirmed' => 'Password confirmation does not match.',
            'is_private_patient' => PatientPracticeSettingGuard::requiredMessage(),
        ];
    }
}
