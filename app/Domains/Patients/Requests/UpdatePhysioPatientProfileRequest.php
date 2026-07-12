<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

use App\Domains\Patients\Enums\BloodType;
use App\Domains\Patients\Enums\NationalityPreset;
use App\Domains\Users\Support\PersonNameRules;
use Illuminate\Validation\Rule;

final class UpdatePhysioPatientProfileRequest
{
    public const E164_PHONE_REGEX = '/^\+[1-9]\d{6,14}$/';

    /** @var list<string> */
    public const EDUCATIONAL_LEVELS = [
        'Primary',
        'Secondary',
        'University',
        'Postgraduate',
    ];
    /**
     * Shared identity fields on `users` (therapist path — pre-activation only).
     *
     * @return array<string, array<int, mixed>>
     */
    public static function userIdentityRules(bool $phoneRequired = true): array
    {
        return array_merge(
            [
                'profileForm.first_name' => PersonNameRules::required(),
                'profileForm.middle_name' => PersonNameRules::optional(),
                'profileForm.last_name' => PersonNameRules::required(),
            ],
            self::personalRules($phoneRequired),
            self::portalPatientIdentityRules(),
        );
    }

    /**
     * Portal identity fields on `patients` — therapist may set when empty;
     * once filled and portal is active, only the patient may change them.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function portalPatientIdentityRules(): array
    {
        return [
            'profileForm.nationality' => ['nullable', 'string', Rule::in(NationalityPreset::formSelectValues())],
            'profileForm.nationality_other' => ['nullable', 'string', 'max:255', 'required_if:profileForm.nationality,Other'],
            'profileForm.address' => ['nullable', 'string', 'max:500'],
            'form_blood_type' => ['nullable', 'string', Rule::in(BloodType::values())],
        ];
    }

    /**
     * Emergency contact fields — always therapist-editable.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function patientContactRules(): array
    {
        return [
            'profileForm.emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'profileForm.emergency_contact_relation' => ['nullable', 'string', 'max:255'],
            'profileForm.family_tel' => ['nullable', 'string', 'regex:'.self::E164_PHONE_REGEX],
        ];
    }

    /**
     * Patient portal — contact fields editable by the patient or guardian.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function patientPortalContactRules(): array
    {
        return [
            'nationality' => ['nullable', 'string', Rule::in(NationalityPreset::formSelectValues())],
            'nationalityOther' => ['nullable', 'string', 'max:255', 'required_if:nationality,Other'],
            'bloodType' => ['nullable', 'string', Rule::in(BloodType::values())],
            'address' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function identityRules(int $patientId): array
    {
        return [
            'profileForm.first_name' => PersonNameRules::required(),
            'profileForm.middle_name' => PersonNameRules::optional(),
            'profileForm.last_name' => PersonNameRules::required(),
            'profileForm.file_no' => ['required', 'string', 'max:100', Rule::unique('patients', 'file_no')->ignore($patientId)],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function personalRules(bool $phoneRequired = true): array
    {
        $phoneRules = $phoneRequired
            ? ['required', 'string', 'regex:'.self::E164_PHONE_REGEX]
            : ['nullable', 'string', 'regex:'.self::E164_PHONE_REGEX];

        return [
            'profileForm.date_of_birth' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'profileForm.gender' => ['required', 'string', 'in:male,female'],
            'profileForm.phone' => $phoneRules,
        ];
    }

    /**
     * Patient Info card (identity + demographics + contact), excluding referral/diagnosis.
     *
     * @param  int       $patientId             primary key of the patient being edited
     * @param  int|null  $emailEditableForUserId  when not null, append email rules for
     *                                            this `users.id` (the patient row's user).
     *                                            null means the email field is locked and
     *                                            no validation should run on it.
     * @return array<string, array<int, mixed>>
     */
    public static function patientInfoRules(int $patientId, ?int $emailEditableForUserId = null, bool $phoneRequired = true): array
    {
        $rules = array_merge(
            self::identityRules($patientId),
            self::personalRules($phoneRequired),
            [
                'profileForm.mother_name' => ['nullable', 'string', 'max:255'],
                'profileForm.nationality' => ['nullable', 'string', Rule::in(NationalityPreset::formSelectValues())],
                'profileForm.nationality_other' => ['nullable', 'string', 'max:255', 'required_if:profileForm.nationality,Other'],
                'profileForm.address' => ['nullable', 'string', 'max:500'],
                'profileForm.profession' => ['nullable', 'string', 'max:255'],
                'profileForm.educational_level' => ['nullable', 'string', Rule::in(self::EDUCATIONAL_LEVELS)],
                'profileForm.marital_status' => ['nullable', 'string', Rule::in(['single', 'married', 'divorced', 'widowed'])],
                'profileForm.nb_children' => ['nullable', 'integer', 'min:0', 'max:50'],
                'profileForm.first_visit_date' => ['nullable', 'date', 'before_or_equal:today'],
                'profileForm.family_tel' => ['nullable', 'string', 'regex:'.self::E164_PHONE_REGEX],
                'profileForm.father_name' => ['nullable', 'string', 'max:255'],
                'profileForm.emergency_contact_name' => ['nullable', 'string', 'max:255'],
                'profileForm.emergency_contact_relation' => ['nullable', 'string', 'max:255'],
                'profileForm.workplace' => ['nullable', 'string', 'max:255'],
                'profileForm.work_phone' => ['nullable', 'string', 'regex:'.self::E164_PHONE_REGEX],
            ],
        );

        if ($emailEditableForUserId !== null) {
            $rules['profileForm.email'] = [
                'nullable',
                'email:rfc',
                'max:255',
                Rule::unique('users', 'email')->ignore($emailEditableForUserId),
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function referralRules(): array
    {
        return [
            'profileForm.reffered_by' => ['nullable', 'string', 'max:255'],
            'profileForm.referred_date' => ['nullable', 'date', 'before_or_equal:today'],
            'profileForm.diagnosis' => ['nullable', 'string', 'max:5000'],
            'profileForm.pmh' => ['nullable', 'string', 'max:5000'],
            'profileForm.family_history' => ['nullable', 'string', 'max:5000'],
            'profileForm.general_health_status' => ['nullable', 'string', 'max:5000'],
            'profileForm.note' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function insuranceRules(): array
    {
        return [
            'profileForm.insurance_provider' => ['nullable', 'string', 'max:255'],
            'profileForm.insurance_holder_name' => ['nullable', 'string', 'max:255'],
            'profileForm.insurance_phone' => ['nullable', 'string', 'max:30'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function activitiesRules(): array
    {
        return [
            'profileForm.activities_personal' => ['nullable', 'string', 'max:5000'],
            'profileForm.activities_work' => ['nullable', 'string', 'max:5000'],
            'profileForm.activities_devices' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function clinicalNoteRules(): array
    {
        return [
            'profileForm.clinical_note' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'profileForm.phone.regex' => 'Phone must be in international format starting with + followed by digits (e.g. +96171110001).',
            'profileForm.family_tel.regex' => 'Family tel. must be in international format (e.g. +1234567890).',
            'profileForm.email.email' => 'Please enter a valid email address.',
            'profileForm.email.unique' => 'This email address is already in use.',
            'profileForm.work_phone.regex' => 'Work phone must be in international format (e.g. +1234567890).',
            'profileForm.first_name.regex' => 'First name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'profileForm.middle_name.regex' => 'Middle name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'profileForm.last_name.regex' => 'Last name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(int $patientId, ?int $emailEditableForUserId = null, bool $phoneRequired = true): array
    {
        return array_merge(
            self::patientInfoRules($patientId, $emailEditableForUserId, $phoneRequired),
            self::referralRules(),
            self::clinicalNoteRules(),
        );
    }
}
