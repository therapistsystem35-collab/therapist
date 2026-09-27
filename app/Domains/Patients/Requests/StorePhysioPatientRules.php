<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

use App\Domains\Patients\Support\PatientPracticeSettingGuard;
use App\Domains\Users\Support\PersonNameRules;
use App\Domains\Users\Support\PhoneNumberRules;
use App\Domains\Users\Support\UserCredentialGuard;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Livewire rule bag for Admin / Physio "Add Patient" modals (not an HTTP FormRequest).
 *
 * Wire paths use `addForm_*` to match Filament page properties.
 * Panel differences are parameters — not copy-pasted rule arrays.
 */
final class StorePhysioPatientRules
{
    /** @var list<string> */
    public const GUARDIAN_RELATIONSHIPS = [
        'mother',
        'father',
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
    ): array {
        $emailRules = ['nullable', 'email', 'max:255'];

        if (! $linkingExistingUser) {
            $emailRules[] = UserCredentialGuard::uniqueEmailRule();
        }

        $rules = [
            'addForm_phone' => $phoneRequired
                ? PhoneNumberRules::required()
                : PhoneNumberRules::optional(),
            'addForm_firstName' => PersonNameRules::required(),
            'addForm_lastName' => PersonNameRules::required(),
            'addForm_middleName' => PersonNameRules::optional(),
            'addForm_dob' => $requireDobGender
                ? ['required', 'date', 'before:today', 'after:1900-01-01']
                : ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'addForm_gender' => $requireDobGender
                ? ['required', 'string', 'in:male,female']
                : ['nullable', 'string', 'in:male,female'],
            'addForm_email' => $emailRules,
        ];

        if ($withPassword) {
            $rules['addForm_password'] = ['nullable', 'string', 'min:8', 'confirmed'];
        }

        if ($withPracticeFlags) {
            $rules['addForm_isClinicPatient'] = ['boolean'];
            $rules['addForm_isPrivatePatient'] = $requirePracticeSelection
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
            $rules['addForm_guardianFirstName'] = PersonNameRules::required();
            $rules['addForm_guardianLastName'] = PersonNameRules::required();
            $rules['addForm_guardianPhone'] = PhoneNumberRules::required();
            $rules['addForm_guardianRelationship'] = [
                'required',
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
        return [
            'addForm_phone.required' => 'Phone number is required.',
            'addForm_phone.regex' => PhoneNumberRules::invalidMessage(),
            'addForm_firstName.required' => 'First name is required.',
            'addForm_firstName.regex' => 'First name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'addForm_lastName.required' => 'Last name is required.',
            'addForm_lastName.regex' => 'Last name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'addForm_middleName.regex' => 'Middle name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'addForm_dob.required' => 'Date of birth is required.',
            'addForm_dob.before' => 'Date of birth must be in the past.',
            'addForm_dob.after' => 'Date of birth must be after 1900-01-01.',
            'addForm_gender.required' => 'Gender is required.',
            'addForm_gender.in' => 'Gender must be either male or female.',
            'addForm_email.email' => 'Please enter a valid email address.',
            'addForm_email.unique' => 'This email address is already registered.',
            'addForm_guardianFirstName.required' => 'Guardian first name is required.',
            'addForm_guardianFirstName.regex' => 'Guardian first name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'addForm_guardianLastName.required' => 'Guardian last name is required.',
            'addForm_guardianLastName.regex' => 'Guardian last name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'addForm_guardianPhone.required' => 'Guardian phone is required.',
            'addForm_guardianPhone.regex' => PhoneNumberRules::invalidMessage(),
            'addForm_guardianRelationship.required' => 'Guardian relationship is required.',
            'addForm_guardianRelationship.in' => 'Please select a valid guardian relationship.',
            'addForm_password.min' => 'Password must be at least 8 characters.',
            'addForm_password.confirmed' => 'Password confirmation does not match.',
            'addForm_isPrivatePatient' => PatientPracticeSettingGuard::requiredMessage(),
        ];
    }
}
