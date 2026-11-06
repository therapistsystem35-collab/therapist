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
            'addForm_phone' => ['nullable', 'string', 'min:4'],
            'addForm_firstName' => ['nullable', 'string', 'max:100'],
            'addForm_lastName' => ['nullable', 'string', 'max:100'],
            'addForm_dob' => ['nullable', 'string'],
            'addForm_email' => ['nullable', 'string'],
            'addForm_isClinicPatient' => ['boolean'],
            'addForm_isPrivatePatient' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'addForm_phone.min' => 'Enter at least 4 digits of phone number to search.',
            'addForm_firstName.max' => 'First name must not exceed 100 characters.',
            'addForm_lastName.max' => 'Last name must not exceed 100 characters.',
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     *
     * @throws ValidationException on `addForm_isClinicPatient` (no practice setting) or `addForm_phone` (too few fields)
     */
    public static function assertSearchable(array $validated): void
    {
        $clinic = (bool) ($validated['addForm_isClinicPatient'] ?? false);
        $private = (bool) ($validated['addForm_isPrivatePatient'] ?? false);
        if (! PatientPracticeSettingGuard::hasAny($clinic, $private)) {
            throw ValidationException::withMessages(['addForm_isClinicPatient' => PatientPracticeSettingGuard::requiredMessage()]);
        }

        $phone = (string) ($validated['addForm_phone'] ?? '');
        $phoneDigits = strlen((string) preg_replace('/\D+/', '', $phone));
        if ($phone !== '' && $phoneDigits >= 4) {
            return;
        }

        $filled = count(array_filter([
            trim((string) ($validated['addForm_firstName'] ?? '')) !== '',
            trim((string) ($validated['addForm_lastName'] ?? '')) !== '',
            trim((string) ($validated['addForm_dob'] ?? '')) !== '',
            trim((string) ($validated['addForm_email'] ?? '')) !== '',
        ]));

        if (($phoneDigits >= 4 ? 1 : 0) + $filled < 2) {
            throw ValidationException::withMessages(['addForm_phone' => self::TOO_FEW_FIELDS]);
        }
    }
}
