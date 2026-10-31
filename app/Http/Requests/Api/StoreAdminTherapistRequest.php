<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\PhoneNumberRules;
use App\Domains\Users\Support\UserCredentialGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * React Batch C — admin create therapist (catalog plan + 1/12 month duration).
 */
final class StoreAdminTherapistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $phone = app(PhoneE164Normalizer::class)->format((string) $this->input('phone', ''));

        $this->merge([
            'phone' => $phone ?? '',
            'email' => trim((string) $this->input('email', '')),
            'type' => trim((string) $this->input('type', TherapistType::PhysicalTherapist->value)),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'min:1', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'min:1', 'max:100'],
            'email' => ['nullable', 'email:rfc', UserCredentialGuard::uniqueEmailRule()],
            'phone' => ['required', 'string', PhoneNumberRules::validationRule(), UserCredentialGuard::uniquePhoneRule()],
            'date_of_birth' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'type' => ['nullable', 'string', Rule::in(array_map(
                static fn (TherapistType $case): string => $case->value,
                TherapistType::cases(),
            ))],
            'license_nb' => ['nullable', 'string', 'max:50'],
            'clinic_address' => ['nullable', 'string', 'max:255'],
            'plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'duration_months' => ['required', 'integer', Rule::in([1, 12])],
            'password' => ['nullable', 'string', 'min:8'],
        ];
    }

    public function toDto(): CreateTherapistDTO
    {
        return CreateTherapistDTO::fromArray([
            'first_name' => $this->input('first_name'),
            'middle_name' => $this->input('middle_name'),
            'last_name' => $this->input('last_name'),
            'email' => $this->input('email'),
            'phone' => $this->input('phone'),
            'date_of_birth' => $this->input('date_of_birth'),
            'type' => $this->input('type'),
            'license_nb' => $this->input('license_nb'),
            'clinic_address' => $this->input('clinic_address'),
            'plan_id' => $this->input('plan_id'),
            'duration_months' => (string) $this->input('duration_months'),
            'password' => $this->input('password'),
        ]);
    }
}
