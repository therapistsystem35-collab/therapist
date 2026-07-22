<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use Illuminate\Database\UniqueConstraintViolationException;

trait MapsTherapistDuplicateUserFields
{
    protected function duplicateUserFieldMessage(UniqueConstraintViolationException $exception): string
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

        return 'A therapist with these account details already exists.';
    }
}
