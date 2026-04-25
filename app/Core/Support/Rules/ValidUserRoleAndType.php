<?php

namespace App\Core\Support\Rules;

use App\Domains\Users\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidUserRoleAndType implements ValidationRule
{
    /**
     * Validate role and type consistency:
     * - role must be 'admin' or 'therapist'
     * - when role is admin, type must be null
     * - when role is therapist, type is required and must be an allowed therapist type
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $role = request()->input('role');
        $type = request()->input('type');

        $allowedRoles = User::allowedRoles();
        $allowedTypes = User::allowedTherapistTypes();

        if ($role && ! in_array($role, $allowedRoles, true)) {
            $fail('The selected role is invalid. Allowed: '.implode(', ', $allowedRoles));

            return;
        }

        if ($role === 'admin') {
            if ($type !== null && $type !== '') {
                $fail('Admin users must not have a therapist type.');
            }

            return;
        }

        if ($role === 'therapist') {
            if ($type === null || $type === '') {
                $fail('Therapist users must have a type.');

                return;
            }
            if (! in_array($type, $allowedTypes, true)) {
                $fail('The selected therapist type is invalid. Allowed: '.implode(', ', $allowedTypes));
            }
        }
    }
}
