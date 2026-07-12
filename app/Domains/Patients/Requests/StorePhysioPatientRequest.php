<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

use App\Domains\Users\Support\PersonNameRules;
use App\Domains\Users\Support\UserCredentialGuard;

final class StorePhysioPatientRequest
{
    /**
     * Validation rules for the physio "Add Patient" modal.
     *
     * When `$linkingExistingUser` is true the therapist is reusing an
     * existing users row (selected from the system dropdown) instead of
     * creating a fresh one. In that case the email field is pre-filled
     * with that user's own address and Rule::unique would always fail
     * against the user we are deliberately reusing. The unique check is
     * therefore dropped — the rest of the field-shape validation
     * (required, format, length) still applies to both flows.
     *
     * Uniqueness for the brand-new-user path is enforced both here and
     * again inside PatientsList::createPatient() (phone) and
     * PatientService::createPatientUser() (find-or-create on phone), so
     * dropping it on the linking path does not weaken the new-user flow.
     *
     * @return array<string, mixed>
     */
    public static function rules(bool $linkingExistingUser = false): array
    {
        $emailRules = ['nullable', 'email', 'max:255'];

        if (! $linkingExistingUser) {
            $emailRules[] = UserCredentialGuard::uniqueEmailRule();
        }

        $phoneRules = ['required', 'string', 'regex:/^\+[1-9]\d{6,14}$/'];

        if (! $linkingExistingUser) {
            $phoneRules[] = UserCredentialGuard::uniquePhoneRule();
        }

        return [
            'createForm.first_name' => PersonNameRules::required(),
            'createForm.middle_name' => PersonNameRules::optional(),
            'createForm.last_name' => PersonNameRules::required(),
            'createForm.date_of_birth' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'createForm.gender' => ['required', 'string', 'in:male,female'],
            'createForm.phone' => $phoneRules,
            'createForm.email' => $emailRules,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'createForm.first_name.required' => 'First name is required.',
            'createForm.first_name.regex' => 'First name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'createForm.middle_name.regex' => 'Middle name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'createForm.last_name.required' => 'Last name is required.',
            'createForm.last_name.regex' => 'Last name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'createForm.date_of_birth.required' => 'Date of birth is required.',
            'createForm.date_of_birth.before' => 'Date of birth must be in the past.',
            'createForm.gender.required' => 'Gender is required.',
            'createForm.phone.required' => 'Phone number is required.',
            'createForm.phone.regex' => 'Phone must start with + followed by digits (e.g. +9613000001).',
            'createForm.phone.unique' => 'This phone number is already registered.',
            'createForm.email.email' => 'Please enter a valid email address.',
            'createForm.email.unique' => 'This email address is already registered.',
        ];
    }
}
