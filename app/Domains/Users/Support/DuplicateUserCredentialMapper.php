<?php

declare(strict_types=1);

namespace App\Domains\Users\Support;

use Illuminate\Database\UniqueConstraintViolationException;

final class DuplicateUserCredentialMapper
{
    public static function message(UniqueConstraintViolationException $exception): string
    {
        $message = $exception->getMessage();

        if (str_contains($message, 'users_phone_unique') || str_contains($message, '(phone)')) {
            return 'This phone number is already registered.';
        }

        if (
            str_contains($message, 'users_email_lower_unique')
            || str_contains($message, 'users_email_unique')
            || str_contains($message, '(email)')
        ) {
            return 'This email is already registered.';
        }

        return 'An account with these details already exists.';
    }
}
