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
 * Field names come from `$fields`: the physio modal sends `addForm_*` ({@see PHYSIO_FIELDS}),
 * the admin API plain names ({@see ADMIN_FIELDS}).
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

    /** @var array<string, string> */
    public const PHYSIO_FIELDS = [
        'phone' => 'addForm_phone',
        'first_name' => 'addForm_firstName',
        'last_name' => 'addForm_lastName',
        'middle_name' => 'addForm_middleName',
        'date_of_birth' => 'addForm_dob',
        'gender' => 'addForm_gender',
        'email' => 'addForm_email',
        'password' => 'addForm_password',
        'is_clinic_patient' => 'addForm_isClinicPatient',
        'is_private_patient' => 'addForm_isPrivatePatient',
        'guardian_first_name' => 'addForm_guardianFirstName',
        'guardian_last_name' => 'addForm_guardianLastName',
        'guardian_phone' => 'addForm_guardianPhone',
        'guardian_relationship' => 'addForm_guardianRelationship',
    ];

    /** @var array<string, string> */
    public const ADMIN_FIELDS = [
        'phone' => 'phone',
        'first_name' => 'first_name',
        'last_name' => 'last_name',
        'middle_name' => 'middle_name',
        'date_of_birth' => 'date_of_birth',
        'gender' => 'gender',
        'email' => 'email',
        'password' => 'password',
        'is_clinic_patient' => 'is_clinic_patient',
        'is_private_patient' => 'is_private_patient',
        'guardian_first_name' => 'guardian_first_name',
        'guardian_last_name' => 'guardian_last_name',
        'guardian_phone' => 'guardian_phone',
        'guardian_relationship' => 'guardian_relationship',
    ];

    /**
     * @param  list<string>  $guardianRelationships
     * @param  array<string, string>  $fields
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
        array $fields = self::PHYSIO_FIELDS,
    ): array {
        $emailRules = ['nullable', 'email', 'max:255'];

        if (! $linkingExistingUser) {
            $emailRules[] = UserCredentialGuard::uniqueEmailRule();
        }

        $rules = [
            $fields['phone'] => $phoneRequired
                ? PhoneNumberRules::required()
                : PhoneNumberRules::optional(),
            $fields['first_name'] => PersonNameRules::required(),
            $fields['last_name'] => PersonNameRules::required(),
            $fields['middle_name'] => PersonNameRules::optional(),
            $fields['date_of_birth'] => [$requireDobGender ? 'required' : 'nullable', 'date', 'before:today', 'after:1900-01-01'],
            $fields['gender'] => [$requireDobGender ? 'required' : 'nullable', 'string', Rule::in(Gender::values())],
            $fields['email'] => $emailRules,
        ];

        if ($withPassword) {
            $rules[$fields['password']] = ['nullable', 'string', 'min:8', ...($passwordConfirmed ? ['confirmed'] : [])];
        }

        if ($withPracticeFlags) {
            $rules[$fields['is_clinic_patient']] = ['boolean'];
            $rules[$fields['is_private_patient']] = $requirePracticeSelection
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
            $rules[$fields['guardian_first_name']] = $guardianRequired ? PersonNameRules::required() : PersonNameRules::optional();
            $rules[$fields['guardian_last_name']] = $guardianRequired ? PersonNameRules::required() : PersonNameRules::optional();
            $rules[$fields['guardian_phone']] = $guardianRequired ? PhoneNumberRules::required() : PhoneNumberRules::optional();
            $rules[$fields['guardian_relationship']] = [
                $guardianRequired ? 'required' : 'nullable',
                'string',
                Rule::in($guardianRelationships),
            ];
        }

        return $rules;
    }

    /**
     * @param  array<string, string>  $fields
     * @return array<string, string>
     */
    public static function messages(array $fields = self::PHYSIO_FIELDS): array
    {
        $nameRegex = static fn (string $label): string => PersonNameRules::messages($label)['regex'];

        return [
            $fields['phone'].'.required' => 'Phone number is required.',
            $fields['phone'].'.regex' => PhoneNumberRules::invalidMessage(),
            $fields['first_name'].'.required' => 'First name is required.',
            $fields['first_name'].'.regex' => $nameRegex('First name'),
            $fields['last_name'].'.required' => 'Last name is required.',
            $fields['last_name'].'.regex' => $nameRegex('Last name'),
            $fields['middle_name'].'.regex' => $nameRegex('Middle name'),
            $fields['date_of_birth'].'.required' => 'Date of birth is required.',
            $fields['date_of_birth'].'.before' => 'Date of birth must be in the past.',
            $fields['date_of_birth'].'.after' => 'Date of birth must be after 1900-01-01.',
            $fields['gender'].'.required' => 'Gender is required.',
            $fields['gender'].'.in' => 'Gender must be either male or female.',
            $fields['email'].'.email' => 'Please enter a valid email address.',
            $fields['email'].'.unique' => 'This email address is already registered.',
            $fields['guardian_first_name'].'.required' => 'Guardian first name is required.',
            $fields['guardian_first_name'].'.regex' => $nameRegex('Guardian first name'),
            $fields['guardian_last_name'].'.required' => 'Guardian last name is required.',
            $fields['guardian_last_name'].'.regex' => $nameRegex('Guardian last name'),
            $fields['guardian_phone'].'.required' => 'Guardian phone is required.',
            $fields['guardian_phone'].'.regex' => PhoneNumberRules::invalidMessage(),
            $fields['guardian_relationship'].'.required' => 'Guardian relationship is required.',
            $fields['guardian_relationship'].'.in' => 'Please select a valid guardian relationship.',
            $fields['password'].'.min' => 'Password must be at least 8 characters.',
            $fields['password'].'.confirmed' => 'Password confirmation does not match.',
            $fields['is_private_patient'] => PatientPracticeSettingGuard::requiredMessage(),
        ];
    }
}
