<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

use Illuminate\Validation\Rule;

/** A therapist adds a guardian to one of their patients. */
final class PhysioPatientGuardianRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:40', 'regex:/^\+?[0-9\s\-()]{7,}$/'],
            'relationship' => ['required', 'string', Rule::in(StorePhysioPatientRules::GUARDIAN_RELATIONSHIPS)],
            'confirmed' => ['nullable', 'boolean'],
        ];
    }
}
