<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

use Illuminate\Validation\Rule;

final class StorePhysioPatientRequest
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'createForm.first_name' => ['required', 'string', 'max:100'],
            'createForm.middle_name' => ['nullable', 'string', 'max:100'],
            'createForm.last_name' => ['required', 'string', 'max:100'],
            'createForm.date_of_birth' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'createForm.gender' => ['required', 'string', 'in:male,female'],
            'createForm.phone' => ['required', 'string', 'regex:/^\+[1-9]\d{6,14}$/'],
            'createForm.email' => [
                'nullable',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'createForm.first_name.required' => 'First name is required.',
            'createForm.last_name.required' => 'Last name is required.',
            'createForm.date_of_birth.required' => 'Date of birth is required.',
            'createForm.date_of_birth.before' => 'Date of birth must be in the past.',
            'createForm.gender.required' => 'Gender is required.',
            'createForm.phone.required' => 'Phone number is required.',
            'createForm.phone.regex' => 'Phone must start with + followed by digits (e.g. +9613000001).',
            'createForm.email.email' => 'Please enter a valid email address.',
            'createForm.email.unique' => 'This email address is already registered.',
        ];
    }
}
