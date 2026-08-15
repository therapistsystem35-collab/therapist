<?php

declare(strict_types=1);

namespace App\Domains\Users\Support;

use App\Domains\Users\DTO\CreateAdminUserData;
use App\Domains\Users\DTO\UpdateAdminUserData;
use App\Domains\Users\Exceptions\InvalidAdminUserDataException;

final class AdminUserFieldGuard
{
    public const string E164_PATTERN = '/^\+[1-9]\d{6,14}$/';

    public const int PASSWORD_MIN_LENGTH = 8;

    public const int PASSWORD_MAX_LENGTH = 255;

    public function assertValidForCreate(CreateAdminUserData $dto): void
    {
        $this->assertName($dto->firstName, 'First name', required: true);
        $this->assertName($dto->middleName, 'Middle name', required: false);
        $this->assertName($dto->lastName, 'Last name', required: true);
        $this->assertEmail($dto->email);
        $this->assertEmailAvailable($dto->email);
        $this->assertPhone($dto->phone);
        $this->assertPhoneAvailable($dto->phone);
        $this->assertPassword($dto->password, required: true);
    }

    public function assertValidForUpdate(UpdateAdminUserData $dto): void
    {
        $this->assertName($dto->firstName, 'First name', required: true);
        $this->assertName($dto->middleName, 'Middle name', required: false);
        $this->assertName($dto->lastName, 'Last name', required: true);
        $this->assertEmail($dto->email);
        $this->assertEmailAvailable($dto->email, $dto->userId);
        $this->assertPhone($dto->phone);
        $this->assertPhoneAvailable($dto->phone, $dto->userId);

        if ($dto->password !== null) {
            $this->assertPassword($dto->password, required: true);
        }
    }

    private function assertName(?string $value, string $label, bool $required): void
    {
        $trimmed = trim((string) $value);

        if ($trimmed === '') {
            if ($required) {
                throw new InvalidAdminUserDataException("{$label} is required.");
            }

            return;
        }

        if (strlen($trimmed) > 100) {
            throw new InvalidAdminUserDataException("{$label} must not exceed 100 characters.");
        }

        if (preg_match(PersonNameRules::PATTERN, $trimmed) !== 1) {
            throw new InvalidAdminUserDataException(
                "{$label} must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.",
            );
        }
    }

    private function assertEmail(string $email): void
    {
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidAdminUserDataException('Please enter a valid email address.');
        }

        if (strlen($email) > 255) {
            throw new InvalidAdminUserDataException('Email must not exceed 255 characters.');
        }
    }

    private function assertPhone(string $phone): void
    {
        if (preg_match(self::E164_PATTERN, $phone) !== 1) {
            throw new InvalidAdminUserDataException('Phone number must be in E.164 format.');
        }
    }

    private function assertEmailAvailable(string $email, ?int $ignoreUserId = null): void
    {
        if (UserCredentialGuard::emailIsReserved($email, $ignoreUserId)) {
            throw new InvalidAdminUserDataException('This email is already registered.');
        }
    }

    private function assertPhoneAvailable(string $phone, ?int $ignoreUserId = null): void
    {
        if (UserCredentialGuard::phoneIsReserved($phone, $ignoreUserId)) {
            throw new InvalidAdminUserDataException('This phone number is already registered.');
        }
    }

    private function assertPassword(string $password, bool $required): void
    {
        if ($password === '') {
            if ($required) {
                throw new InvalidAdminUserDataException('Password is required.');
            }

            return;
        }

        $length = strlen($password);

        if ($length < self::PASSWORD_MIN_LENGTH) {
            throw new InvalidAdminUserDataException(
                'Password must be at least '.self::PASSWORD_MIN_LENGTH.' characters.',
            );
        }

        if ($length > self::PASSWORD_MAX_LENGTH) {
            throw new InvalidAdminUserDataException(
                'Password must not exceed '.self::PASSWORD_MAX_LENGTH.' characters.',
            );
        }
    }
}
