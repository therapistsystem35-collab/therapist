<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Support;

use Illuminate\Database\UniqueConstraintViolationException;

final class TherapistDuplicateAccount
{
    /**
     * @return array{field: string, message: string}
     */
    public static function from(UniqueConstraintViolationException $exception): array
    {
        $message = $exception->getMessage();

        if (str_contains($message, 'users_phone_unique') || str_contains($message, '(phone)')) {
            return ['field' => 'phone', 'message' => 'This phone number is already registered.'];
        }

        if (
            str_contains($message, 'users_email_lower_unique')
            || str_contains($message, 'users_email_unique')
            || str_contains($message, '(email)')
        ) {
            return ['field' => 'email', 'message' => 'This email is already registered.'];
        }

        return ['field' => 'email', 'message' => 'A therapist with these account details already exists.'];
    }
}
