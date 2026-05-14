<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

use Illuminate\Validation\Rule;

final class UpdatePhysioPatientProfileRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function identityRules(int $patientId): array
    {
        return [
            'profileForm.first_name' => ['required', 'string', 'max:100'],
            'profileForm.middle_name' => ['nullable', 'string', 'max:100'],
            'profileForm.last_name' => ['required', 'string', 'max:100'],
            'profileForm.file_no' => ['required', 'string', 'max:100', Rule::unique('patients', 'file_no')->ignore($patientId)],
            'profileForm.physio_code' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function personalRules(): array
    {
        return [
            'profileForm.dob' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'profileForm.gender' => ['required', 'string', 'in:male,female'],
            'profileForm.phone' => ['required', 'string', 'regex:/^\+961[0-9]{6,10}$/'],
            'profileForm.email' => ['nullable', 'email', 'max:255'],
        ];
    }

    /**
     * Patient Info card (identity + demographics + contact), excluding referral/diagnosis.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function patientInfoRules(int $patientId): array
    {
        return array_merge(
            self::identityRules($patientId),
            self::personalRules(),
            [
                'profileForm.mother_name' => ['nullable', 'string', 'max:255'],
                'profileForm.nationality' => ['nullable', 'string', Rule::in(['L', 'Syr', 'Pal', 'Other'])],
                'profileForm.nationality_other' => ['nullable', 'string', 'max:255', 'required_if:profileForm.nationality,Other'],
                'profileForm.address' => ['nullable', 'string', 'max:500'],
                'profileForm.profession' => ['nullable', 'string', 'max:255'],
                'profileForm.educational_level' => ['nullable', 'string', 'max:255'],
                'profileForm.marital_status' => ['nullable', 'string', Rule::in(['single', 'married', 'divorced', 'widowed'])],
                'profileForm.nb_children' => ['nullable', 'integer', 'min:0', 'max:50'],
                'profileForm.first_visit_date' => ['nullable', 'date'],
                'profileForm.family_tel' => ['nullable', 'string', 'regex:/^\+[1-9]\d{6,14}$/'],
                'profileForm.father_name' => ['nullable', 'string', 'max:255'],
            ],
        );
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function referralRules(): array
    {
        return [
            'profileForm.reffered_by' => ['nullable', 'string', 'max:255'],
            'profileForm.referred_date' => ['nullable', 'date'],
            'profileForm.diagnosis' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function noteRules(): array
    {
        return [
            'profileForm.note' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'profileForm.phone.regex' => 'Phone must be a Lebanon number starting with +961 followed by digits.',
            'profileForm.family_tel.regex' => 'Family tel. must be in international format (e.g. +1234567890).',
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(int $patientId): array
    {
        return array_merge(
            self::patientInfoRules($patientId),
            self::referralRules(),
            self::noteRules(),
        );
    }
}
