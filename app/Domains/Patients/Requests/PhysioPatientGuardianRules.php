<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

use App\Domains\Users\Support\PhoneNumberRules;
use Illuminate\Validation\Rule;

/** A therapist adds a guardian to one of their patients. The phone uses the shared panel rule (Lebanon 7 or 8 digits). */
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
            'phone' => [...PhoneNumberRules::required(), 'max:40'],
            'relationship' => ['required', 'string', Rule::in(StorePhysioPatientRules::GUARDIAN_RELATIONSHIPS)],
            'confirmed' => ['nullable', 'boolean'],
        ];
    }
}
