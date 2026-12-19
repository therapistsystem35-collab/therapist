<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

final class PatientPracticeSettingRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'is_clinic_patient' => ['required', 'boolean'],
            'is_private_patient' => ['required', 'boolean'],
        ];
    }
}
