<?php

declare(strict_types=1);

namespace App\Domains\Users\Requests;

use App\Domains\Users\Support\UserCredentialGuard;
use Illuminate\Validation\Rules\Password;

/**
 * The signed-in admin's own account on the system settings page (`formProfile.*`, `formPassword.*`).
 */
final class AdminAccountRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function profile(int $userId): array
    {
        return [
            'formProfile.email' => ['required', 'email', 'max:255', UserCredentialGuard::uniqueEmailRule($userId)],
            'formProfile.phone' => ['required', 'string', 'max:20', UserCredentialGuard::uniquePhoneRule($userId)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function profileAttributes(): array
    {
        return [
            'formProfile.email' => 'email',
            'formProfile.phone' => 'phone number',
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function password(): array
    {
        return [
            'formPassword.password' => ['required', 'string', Password::default()],
            'formPassword.confirm_password' => ['required', 'string', 'same:formPassword.password'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function passwordAttributes(): array
    {
        return [
            'formPassword.password' => 'password',
            'formPassword.confirm_password' => 'password confirmation',
        ];
    }
}
