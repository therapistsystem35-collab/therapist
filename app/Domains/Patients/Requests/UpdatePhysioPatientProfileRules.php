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
     * Portal identity fields on `patients` — therapist may set when empty;
     * once filled and portal is active, only the patient may change them.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function portalPatientIdentityRules(): array
    {
        return [
            'nationality' => ['nullable', 'string', NationalityHelper::validationRule()],
            'address' => ['nullable', 'string', 'max:500'],
            'blood_type' => ['nullable', 'string', Rule::in(BloodType::values())],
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
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_relation' => ['nullable', 'string', 'max:255'],
            'family_tel' => PhoneNumberRules::optional(),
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
     * Clinical Intake tab — social/background fields (no portal identity).
     *
     * @return array<string, array<int, mixed>>
     */
    public static function clinicalSocialRules(): array
    {
        return [
            'profession' => ['nullable', 'string', 'max:255'],
            'educational_level' => ['nullable', 'string', Rule::in(self::EDUCATIONAL_LEVELS)],
            'marital_status' => ['nullable', 'string', Rule::in(['single', 'married', 'divorced', 'widowed'])],
            'nb_children' => ['nullable', 'integer', 'min:0', 'max:50'],
            'mother_name' => ['nullable', 'string', 'max:255'],
            'father_name' => ['nullable', 'string', 'max:255'],
            'first_visit_date' => ['nullable', 'date', 'before_or_equal:today'],
            'workplace' => ['nullable', 'string', 'max:255'],
            'work_phone' => PhoneNumberRules::optional(),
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
    public static function insuranceRules(): array
    {
        return [
            'insurance_provider' => ['nullable', 'string', 'max:255'],
            'insurance_holder_name' => ['nullable', 'string', 'max:255'],
            'insurance_phone' => PhoneNumberRules::optional(),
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
            'activities_personal' => ['nullable', 'string', 'max:5000'],
            'activities_work' => ['nullable', 'string', 'max:5000'],
            'activities_leisure' => ['nullable', 'string', 'max:5000'],
            'activities_devices' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function clinicalNoteRules(): array
    {
        return [
            'clinical_note' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'phone.regex' => PhoneNumberRules::invalidMessage(),
            'family_tel.regex' => PhoneNumberRules::invalidMessage(),
            'email.email' => __('account.validation.email_invalid'),
            'email.unique' => __('account.validation.email_taken'),
            'work_phone.regex' => PhoneNumberRules::invalidMessage(),
            'insurance_phone.regex' => PhoneNumberRules::invalidMessage(),
            'first_name.regex' => PersonNameRules::messages('First name')['regex'],
            'middle_name.regex' => PersonNameRules::messages('Middle name')['regex'],
            'last_name.regex' => PersonNameRules::messages('Last name')['regex'],
        ];
    }
}
