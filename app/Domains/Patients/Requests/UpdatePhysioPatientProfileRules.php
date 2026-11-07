<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

use App\Domains\Patients\Enums\BloodType;
use App\Domains\Patients\Support\NationalityHelper;
use App\Domains\Users\Enums\Gender;
use App\Domains\Users\Support\PersonNameRules;
use App\Domains\Users\Support\PhoneNumberRules;
use Illuminate\Validation\Rule;

final class UpdatePhysioPatientProfileRules
{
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
            'profileForm.nationality' => ['nullable', 'string', NationalityHelper::validationRule()],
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
            'profileForm.family_tel' => PhoneNumberRules::optional(),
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
            'nationality' => ['nullable', 'string', NationalityHelper::validationRule()],
            'bloodType' => ['nullable', 'string', Rule::in(BloodType::values())],
            'address' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Patient portal — flat camelCase identity props on Profile page.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function patientPortalIdentityRules(int $targetUserId, bool $phoneRequired = true): array
    {
        $phoneRules = $phoneRequired
            ? PhoneNumberRules::required()
            : PhoneNumberRules::optional();

        return [
            'firstName' => PersonNameRules::required(),
            'lastName' => PersonNameRules::required(),
            'middleName' => PersonNameRules::optional(),
            'dateOfBirth' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'gender' => ['required', 'string', Rule::in(Gender::values())],
            'phone' => $phoneRules,
            'email' => [
                'nullable',
                'email:rfc',
                'max:255',
                Rule::unique('users', 'email')->ignore($targetUserId),
            ],
        ];
    }

    /**
     * Patient portal profile form: identity and contact fields, with the phone required on the patient's own profile.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function patientPortalRules(int $targetUserId, bool $phoneRequired): array
    {
        return array_merge(
            self::patientPortalIdentityRules($targetUserId, $phoneRequired),
            self::patientPortalContactRules(),
        );
    }

    /**
     * @return array<string, string>
     */
    public static function patientPortalMessages(): array
    {
        return ['phone.regex' => PhoneNumberRules::invalidMessage()];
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
        return [
            'profileForm.date_of_birth' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'profileForm.gender' => ['required', 'string', Rule::in(Gender::values())],
            'profileForm.phone' => $phoneRequired ? PhoneNumberRules::required() : PhoneNumberRules::optional(),
        ];
    }

    /**
     * Patient Info card (identity + demographics + contact), excluding referral/diagnosis.
     *
     * @param  int  $patientId  primary key of the patient being edited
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
                'profileForm.nationality' => ['nullable', 'string', NationalityHelper::validationRule()],
                'profileForm.address' => ['nullable', 'string', 'max:500'],
                'profileForm.profession' => ['nullable', 'string', 'max:255'],
                'profileForm.educational_level' => ['nullable', 'string', Rule::in(self::EDUCATIONAL_LEVELS)],
                'profileForm.marital_status' => ['nullable', 'string', Rule::in(['single', 'married', 'divorced', 'widowed'])],
                'profileForm.nb_children' => ['nullable', 'integer', 'min:0', 'max:50'],
                'profileForm.first_visit_date' => ['nullable', 'date', 'before_or_equal:today'],
                'profileForm.family_tel' => PhoneNumberRules::optional(),
                'profileForm.father_name' => ['nullable', 'string', 'max:255'],
                'profileForm.emergency_contact_name' => ['nullable', 'string', 'max:255'],
                'profileForm.emergency_contact_relation' => ['nullable', 'string', 'max:255'],
                'profileForm.workplace' => ['nullable', 'string', 'max:255'],
                'profileForm.work_phone' => PhoneNumberRules::optional(),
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
     * Clinical Intake tab — social/background fields (no portal identity).
     *
     * @return array<string, array<int, mixed>>
     */
    public static function clinicalSocialRules(): array
    {
        return [
            'profileForm.profession' => ['nullable', 'string', 'max:255'],
            'profileForm.educational_level' => ['nullable', 'string', Rule::in(self::EDUCATIONAL_LEVELS)],
            'profileForm.marital_status' => ['nullable', 'string', Rule::in(['single', 'married', 'divorced', 'widowed'])],
            'profileForm.nb_children' => ['nullable', 'integer', 'min:0', 'max:50'],
            'profileForm.mother_name' => ['nullable', 'string', 'max:255'],
            'profileForm.father_name' => ['nullable', 'string', 'max:255'],
            'profileForm.first_visit_date' => ['nullable', 'date', 'before_or_equal:today'],
            'profileForm.workplace' => ['nullable', 'string', 'max:255'],
            'profileForm.work_phone' => PhoneNumberRules::optional(),
        ];
    }

    /**
     * Combined Clinical Intake form (social + clinical note only).
     *
     * @return array<string, array<int, mixed>>
     */
    public static function clinicalIntakeRules(): array
    {
        return array_merge(
            self::clinicalSocialRules(),
            self::clinicalNoteRules(),
        );
    }

    /**
     * Subjective info Overview tab: identity, emergency contact and insurance.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function subjectiveOverviewRules(): array
    {
        return array_merge(
            self::patientContactRules(),
            self::insuranceRules(),
            self::portalPatientIdentityRules(),
        );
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
            'profileForm.insurance_phone' => PhoneNumberRules::optional(),
        ];
    }

    /**
     * Legacy combined Insurance & Referral tab form rules.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function insuranceReferralRules(): array
    {
        return array_merge(
            self::insuranceRules(),
            self::referralRules(),
        );
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function diagnosisFamilyHistoryRules(): array
    {
        return [
            'profileForm.diagnosis' => ['nullable', 'string', 'max:5000'],
            'profileForm.family_history' => ['nullable', 'string', 'max:5000'],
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
     * Case Details — patient-level referral + reason for referral (shared across cases).
     *
     * @return array<string, array<int, mixed>>
     */
    public static function caseDetailReferralRules(): array
    {
        return [
            'caseReferralEdit_reffered_by' => ['nullable', 'string', 'max:255'],
            'caseReferralEdit_referred_date' => ['nullable', 'date', 'before_or_equal:today'],
            'caseReferralEdit_note' => ['nullable', 'string', 'max:5000'],
            'caseReferralEdit_pmh' => ['nullable', 'string', 'max:5000'],
            'caseReferralEdit_family_history' => ['nullable', 'string', 'max:5000'],
            'caseReferralEdit_general_health_status' => ['nullable', 'string', 'max:5000'],
            'caseReferralEdit_referral_medication' => ['nullable', 'string', 'max:5000'],
            'caseReferralEdit_diagnosis' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * Case Details — case-scoped activities limits.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function caseDetailActivitiesRules(): array
    {
        return [
            'caseActivitiesEdit_activities_personal' => ['nullable', 'string', 'max:5000'],
            'caseActivitiesEdit_activities_work' => ['nullable', 'string', 'max:5000'],
            'caseActivitiesEdit_activities_leisure' => ['nullable', 'string', 'max:5000'],
            'caseActivitiesEdit_activities_devices' => ['nullable', 'string', 'max:5000'],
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
            'profileForm.phone.regex' => PhoneNumberRules::invalidMessage(),
            'profileForm.family_tel.regex' => PhoneNumberRules::invalidMessage(),
            'profileForm.email.email' => 'Please enter a valid email address.',
            'profileForm.email.unique' => 'This email address is already in use.',
            'profileForm.work_phone.regex' => PhoneNumberRules::invalidMessage(),
            'profileForm.insurance_phone.regex' => PhoneNumberRules::invalidMessage(),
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
