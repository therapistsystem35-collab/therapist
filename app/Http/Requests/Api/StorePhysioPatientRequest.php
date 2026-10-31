<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Requests\StorePhysioPatientRules;
use App\Domains\Users\Support\PersonNameRules;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\PhoneNumberRules;
use App\Domains\Users\Support\UserCredentialGuard;
use Illuminate\Foundation\Http\FormRequest;

/**
 * React Batch C — physio create patient (direct create; no link-existing yet).
 */
final class StorePhysioPatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'phone' => app(PhoneE164Normalizer::class)->format((string) $this->input('phone', '')) ?? '',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'first_name' => PersonNameRules::required(),
            'last_name' => PersonNameRules::required(),
            'middle_name' => PersonNameRules::optional(),
            'phone' => PhoneNumberRules::required(),
            'email' => ['nullable', 'email', 'max:255', UserCredentialGuard::uniqueEmailRule()],
            'date_of_birth' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'gender' => ['nullable', 'string', 'in:male,female'],
            'is_clinic_patient' => ['sometimes', 'boolean'],
            'is_private_patient' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'first_name.required' => StorePhysioPatientRules::messages()['addForm_firstName.required'],
            'last_name.required' => StorePhysioPatientRules::messages()['addForm_lastName.required'],
            'phone.required' => StorePhysioPatientRules::messages()['addForm_phone.required'],
            'phone.regex' => StorePhysioPatientRules::messages()['addForm_phone.regex'],
        ];
    }

    public function toDto(int $therapistUserId): CreatePatientData
    {
        $isClinic = $this->boolean('is_clinic_patient', true);
        $isPrivate = $this->boolean('is_private_patient', false);

        if (! $isClinic && ! $isPrivate) {
            $isClinic = true;
        }

        $dob = trim((string) $this->input('date_of_birth', ''));
        $gender = trim((string) $this->input('gender', ''));
        $middle = trim((string) $this->input('middle_name', ''));
        $email = trim((string) $this->input('email', ''));
        $phone = trim((string) $this->input('phone', ''));

        return new CreatePatientData(
            therapistUserId: $therapistUserId,
            firstName: trim((string) $this->input('first_name')),
            middleName: $middle !== '' ? $middle : null,
            lastName: trim((string) $this->input('last_name')),
            dateOfBirth: $dob,
            gender: $gender,
            phone: $phone !== '' ? $phone : null,
            email: $email !== '' ? $email : null,
            isClinicPatient: $isClinic,
            isPrivatePatient: $isPrivate,
        );
    }
}
