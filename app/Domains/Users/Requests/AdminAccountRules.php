<?php

declare(strict_types=1);

namespace App\Domains\Users\Requests;

use App\Domains\Users\Support\UserCredentialGuard;
use Illuminate\Validation\Rules\Password;

/**
 * The signed-in admin's own account on the system settings page.
 */
final class AdminAccountRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function profile(int $userId): array
    {
        return [
            'email' => ['required', 'email', 'max:255', UserCredentialGuard::uniqueEmailRule($userId)],
            'phone' => ['required', 'string', 'max:20', UserCredentialGuard::uniquePhoneRule($userId)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function profileAttributes(): array
    {
        return [
            'email' => 'email',
            'phone' => 'phone number',
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function password(): array
    {
        return [
            'password' => ['required', 'string', Password::default()],
            'confirm_password' => ['required', 'string', 'same:password'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function passwordAttributes(): array
    {
        return [
            'password' => 'password',
            'confirm_password' => 'password confirmation',
        ];
    }
}
