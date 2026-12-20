<?php

declare(strict_types=1);

namespace App\Domains\Users\Requests;

use Illuminate\Validation\Rules\Password;

/**
 * A signed-in user's password change (physio settings, Security tab).
 */
final class ChangeOwnPasswordRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', Password::default()],
            'password_confirmation' => ['required', 'string', 'same:password'],
        ];
    }

    /**
     * PUT /api/me/password (patient portal). The current password is checked afterwards so a wrong one
     * answers "The current password is incorrect." on `current_password`.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function portalRules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', Password::min(8)],
            'password_confirmation' => ['required', 'string', 'same:password'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'current_password' => 'current password',
            'password' => 'new password',
            'password_confirmation' => 'password confirmation',
        ];
    }
}
