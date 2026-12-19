<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

use App\Domains\Patients\Support\PatientPracticeSettingGuard;
use Illuminate\Validation\ValidationException;

/**
 * The "Search" step of the physio add-patient modal. A search needs a practice setting and either a
 * phone (4+ digits) or any 2 of name, date of birth and email.
 */
final class SearchPhysioPatientsRules
{
    public const TOO_FEW_FIELDS = 'Enter a phone number, or fill in at least 2 other fields (name, date of birth, or email) to search.';

    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'phone' => ['nullable', 'string', 'min:4'],
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'date_of_birth' => ['nullable', 'string'],
            'email' => ['nullable', 'string'],
            'is_clinic_patient' => ['boolean'],
            'is_private_patient' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'phone.min' => 'Enter at least 4 digits of phone number to search.',
            'first_name.max' => 'First name must not exceed 100 characters.',
            'last_name.max' => 'Last name must not exceed 100 characters.',
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     *
     * @throws ValidationException on `is_clinic_patient` (no practice setting) or `phone` (too few fields)
     */
    public static function assertSearchable(array $validated): void
    {
        $clinic = (bool) ($validated['is_clinic_patient'] ?? false);
        $private = (bool) ($validated['is_private_patient'] ?? false);
        if (! PatientPracticeSettingGuard::hasAny($clinic, $private)) {
            throw ValidationException::withMessages(['is_clinic_patient' => PatientPracticeSettingGuard::requiredMessage()]);
        }

        $phone = (string) ($validated['phone'] ?? '');
        $phoneDigits = strlen((string) preg_replace('/\D+/', '', $phone));
        if ($phone !== '' && $phoneDigits >= 4) {
            return;
        }

        $filled = count(array_filter([
            trim((string) ($validated['first_name'] ?? '')) !== '',
            trim((string) ($validated['last_name'] ?? '')) !== '',
            trim((string) ($validated['date_of_birth'] ?? '')) !== '',
            trim((string) ($validated['email'] ?? '')) !== '',
        ]));

        if (($phoneDigits >= 4 ? 1 : 0) + $filled < 2) {
            throw ValidationException::withMessages(['phone' => self::TOO_FEW_FIELDS]);
        }
    }
}
