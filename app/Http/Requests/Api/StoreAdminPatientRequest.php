<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\DTO\AdminCreatePatientData;
use App\Domains\Patients\Requests\StorePhysioPatientRules;
use App\Domains\Users\Support\PersonNameRules;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\PhoneNumberRules;
use App\Domains\Users\Support\UserCredentialGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

/**
 * React Batch C — admin create patient (new user + therapist link).
 */
final class StoreAdminPatientRequest extends FormRequest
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
            'date_of_birth' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'gender' => ['required', 'string', 'in:male,female'],
            'therapist_id' => ['required', 'string'],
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
            'therapist_id.required' => 'Select a therapist.',
            'phone.required' => StorePhysioPatientRules::messages()['addForm_phone.required'],
        ];
    }

    public function toDto(): AdminCreatePatientData
    {
        try {
            $profileId = EncryptedId::decode(trim((string) $this->input('therapist_id')));
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'therapist_id' => ['Select a valid therapist.'],
            ]);
        }

        $isClinic = $this->boolean('is_clinic_patient', true);
        $isPrivate = $this->boolean('is_private_patient', false);
        $middle = trim((string) $this->input('middle_name', ''));
        $email = trim((string) $this->input('email', ''));
        $phone = trim((string) $this->input('phone', ''));

        return new AdminCreatePatientData(
            phone: $phone !== '' ? $phone : null,
            firstName: trim((string) $this->input('first_name')),
            lastName: trim((string) $this->input('last_name')),
            middleName: $middle !== '' ? $middle : null,
            dateOfBirth: trim((string) $this->input('date_of_birth')),
            gender: trim((string) $this->input('gender')),
            email: $email !== '' ? $email : null,
            therapistProfileId: $profileId,
            existingUserId: null,
            isClinicPatient: $isClinic,
            isPrivatePatient: $isPrivate,
        );
    }
}
