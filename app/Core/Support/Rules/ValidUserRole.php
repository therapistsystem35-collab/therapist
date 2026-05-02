<?php

declare(strict_types=1);

namespace App\Core\Support\Rules;

use App\Domains\Users\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Ensures users.role is one of the configured roles (admin, therapist, patient).
 *
 * Therapist specialization lives on therapist_profiles.type, not on the user record.
 * If a legacy `type` field is submitted on the user payload, it is rejected so data
 * cannot drift onto the wrong layer.
 */
class ValidUserRole implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $role = is_string($value) ? $value : null;

        if ($role === null || $role === '') {
            $fail('The role is required.');

            return;
        }

        $allowedRoles = User::allowedRoles();

        if (! in_array($role, $allowedRoles, true)) {
            $fail('The selected role is invalid. Allowed: '.implode(', ', $allowedRoles));

            return;
        }

        $legacyUserType = request()->input('type');
        if ($legacyUserType !== null && $legacyUserType !== '') {
            $fail('Therapist specialization belongs on the therapist profile, not on the user.');

            return;
        }
    }
}
