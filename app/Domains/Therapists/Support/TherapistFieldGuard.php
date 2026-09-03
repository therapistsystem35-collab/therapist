<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Support;

use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Exceptions\InvalidTherapistDataException;
use App\Domains\Patients\Support\PhoneNumberRules;
use App\Domains\Users\Support\UserCredentialGuard;
use Carbon\CarbonImmutable;

final class TherapistFieldGuard
{
    public function assertValidForCreate(CreateTherapistDTO $dto, string $normalizedPhone): void
    {
        $this->assertNonBlankName($dto->firstName, 'First name');
        $this->assertNonBlankName($dto->lastName, 'Last name');

        if ($dto->middleName !== null && $dto->middleName !== '') {
            $this->assertNamePattern($dto->middleName, 'Middle name');
        }

        if ($dto->email !== null && $dto->email !== '') {
            $this->assertEmail($dto->email);
            $this->assertEmailAvailable($dto->email);
        }

        $this->assertPhone($normalizedPhone);
        $this->assertPhoneAvailable($normalizedPhone);

        if ($dto->dateOfBirth !== null && $dto->dateOfBirth !== '') {
            $this->assertDateOfBirth($dto->dateOfBirth);
        }

        $this->assertTherapistType($dto->type);

        if ($dto->licenseNb !== null && $dto->licenseNb !== '') {
            $this->assertLicenseNumber($dto->licenseNb);
        }
    }

    public function assertValidForUpdate(int $therapistUserId, UpdateTherapistDTO $dto, ?string $normalizedPhone): void
    {
        if ($dto->firstName !== null) {
            $this->assertNonBlankName($dto->firstName, 'First name');
            $this->assertNamePattern($dto->firstName, 'First name');
        }

        if ($dto->middleName !== null && $dto->middleName !== '') {
            $this->assertNamePattern($dto->middleName, 'Middle name');
        }

        if ($dto->lastName !== null) {
            $this->assertNonBlankName($dto->lastName, 'Last name');
            $this->assertNamePattern($dto->lastName, 'Last name');
        }

        if ($dto->email !== null && $dto->email !== '') {
            $this->assertEmail($dto->email);
            $this->assertEmailAvailable($dto->email, $therapistUserId);
        }

        if ($normalizedPhone !== null && $normalizedPhone !== '') {
            $this->assertPhone($normalizedPhone);
            $this->assertPhoneAvailable($normalizedPhone, $therapistUserId);
        }

        if ($dto->dateOfBirth !== null && $dto->dateOfBirth !== '') {
            $this->assertDateOfBirth($dto->dateOfBirth);
        }

        if ($dto->type !== null) {
            $this->assertTherapistType($dto->type);
        }

        if ($dto->licenseNb !== null && $dto->licenseNb !== '') {
            $this->assertLicenseNumber($dto->licenseNb);
        }
    }

    private function assertNonBlankName(string $value, string $label): void
    {
        if (trim($value) === '') {
            throw new InvalidTherapistDataException("{$label} is required.");
        }
    }

    private function assertNamePattern(string $value, string $label): void
    {
        if (! preg_match(TherapistValidationRules::NAME_PATTERN, $value)) {
            throw new InvalidTherapistDataException(
                "{$label} must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.",
            );
        }
    }

    private function assertEmail(string $email): void
    {
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidTherapistDataException('Please enter a valid email address.');
        }
    }

    private function assertPhone(string $phone): void
    {
        if (! PhoneNumberRules::isValid($phone)) {
            throw new InvalidTherapistDataException(
                PhoneNumberRules::isLebanonE164($phone)
                    ? PhoneNumberRules::lebanonMessage()
                    : 'Phone number must be in E.164 format.',
            );
        }
    }

    private function assertEmailAvailable(string $email, ?int $ignoreUserId = null): void
    {
        if (UserCredentialGuard::emailIsReserved($email, $ignoreUserId)) {
            throw new InvalidTherapistDataException('This email is already registered.');
        }
    }

    private function assertPhoneAvailable(string $phone, ?int $ignoreUserId = null): void
    {
        if (UserCredentialGuard::phoneIsReserved($phone, $ignoreUserId)) {
            throw new InvalidTherapistDataException('This phone number is already registered.');
        }
    }

    private function assertDateOfBirth(string $dateOfBirth): void
    {
        try {
            $date = CarbonImmutable::parse($dateOfBirth)->startOfDay();
        } catch (\Throwable) {
            throw new InvalidTherapistDataException('Please enter a valid date of birth.');
        }

        $min = CarbonImmutable::parse('1900-01-01')->startOfDay();
        $today = CarbonImmutable::today();

        if ($date->lte($min) || $date->gte($today)) {
            throw new InvalidTherapistDataException('Date of birth must be after 1900-01-01 and before today.');
        }
    }

    private function assertTherapistType(TherapistType $type): void
    {
        if (! in_array($type, TherapistType::cases(), true)) {
            throw new InvalidTherapistDataException('Invalid therapist type selected.');
        }
    }

    private function assertLicenseNumber(string $licenseNb): void
    {
        if (! preg_match(TherapistValidationRules::LICENSE_PATTERN, $licenseNb)) {
            throw new InvalidTherapistDataException('License number may only contain letters, numbers, and hyphens.');
        }
    }
}
