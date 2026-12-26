<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Maps Postgres unique-constraint violations (SQLSTATE 23505) on patient
 * create / identity-edit paths to the messages and branch outcomes the UI
 * already understands. DB constraints remain the source of truth; PHP
 * pre-checks are UX/idempotency only.
 */
final class PatientUniqueConstraint
{
    public const PATIENTS_USER_THERAPIST = 'patients_user_therapist_unique';

    public const USERS_PHONE = 'users_phone_unique';

    public const USERS_EMAIL = 'users_email_unique';

    public static function is(UniqueConstraintViolationException $exception, string $constraint): bool
    {
        $message = $exception->getMessage();

        return str_contains($message, $constraint)
            || ($constraint === self::USERS_PHONE && str_contains($message, '(phone)'))
            || ($constraint === self::USERS_EMAIL && str_contains($message, '(email)'))
            || ($constraint === self::PATIENTS_USER_THERAPIST
                && str_contains($message, '(user_id, therapist_id)'));
    }

    public static function phoneAlreadyRegisteredMessage(): string
    {
        return 'This phone number is already registered.';
    }

    public static function emailAlreadyRegisteredMessage(): string
    {
        return 'This email address is already registered.';
    }

    public static function phoneInUseByAnotherAccountMessage(): string
    {
        return 'Phone already in use by another account.';
    }

    public static function emailInUseByAnotherAccountMessage(): string
    {
        return 'Email already in use by another account.';
    }

    /**
     * Field an identity-edit conflict belongs on. Null when the message is not one of those two.
     */
    public static function identityField(string $message): ?string
    {
        return match ($message) {
            self::emailInUseByAnotherAccountMessage() => 'email',
            self::phoneInUseByAnotherAccountMessage() => 'phone',
            default => null,
        };
    }
}
