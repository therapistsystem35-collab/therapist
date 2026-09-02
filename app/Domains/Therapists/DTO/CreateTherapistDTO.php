<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

use App\Domains\Therapists\Enums\TherapistType;

class CreateTherapistDTO
{
    public function __construct(
        // User account
        public readonly string $firstName,
        public readonly ?string $middleName,
        public readonly string $lastName,
        public readonly ?string $email,

        // Therapist profile
        public readonly TherapistType $type,
        public readonly ?string $licenseNb,
        public readonly string $phone,
        public readonly ?string $dateOfBirth,
        public readonly ?string $clinicAddress,

        // Subscription
        public readonly int $planId,
        public readonly ?int $durationMonths = null,
        public readonly ?int $durationDays = null,
        public readonly ?int $discountId = null,
        public readonly ?string $password = null,
        public readonly ?int $customDurationMonths = null,
        public readonly ?float $customDiscountPercent = null,
    ) {}

    public static function fromArray(array $data): self
    {
        [$durationMonths, $durationDays, $customDurationMonths] = self::resolveDuration($data);

        $rawType = trim((string) ($data['type'] ?? ''));

        return new self(
            firstName: trim((string) $data['first_name']),
            middleName: self::optionalString($data, 'middle_name'),
            lastName: trim((string) $data['last_name']),
            email: self::optionalString($data, 'email'),
            type: $rawType !== ''
                ? (TherapistType::tryFrom($rawType) ?? TherapistType::PhysicalTherapist)
                : TherapistType::PhysicalTherapist,
            licenseNb: self::optionalString($data, 'license_nb'),
            phone: $data['phone'],
            dateOfBirth: self::optionalString($data, 'date_of_birth'),
            clinicAddress: self::optionalString($data, 'clinic_address'),
            planId: (int) $data['plan_id'],
            durationMonths: $durationMonths,
            durationDays: $durationDays,
            discountId: isset($data['discount_id']) && $data['discount_id'] !== '' && $data['discount_id'] !== null
                ? (int) $data['discount_id']
                : null,
            password: self::optionalString($data, 'password'),
            customDurationMonths: $customDurationMonths,
            customDiscountPercent: $customDurationMonths !== null
                ? (float) ($data['custom_discount_percent'] ?? 0)
                : null,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: ?int, 1: ?int, 2: ?int} Catalog months, catalog days, custom months.
     */
    private static function resolveDuration(array $data): array
    {
        $raw = (string) ($data['duration_months'] ?? '');

        if (str_starts_with($raw, 'd:')) {
            $days = (int) substr($raw, 2);

            return [null, $days > 0 ? $days : null, null];
        }

        if (str_starts_with($raw, 'c:')) {
            $months = (int) substr($raw, 2);

            return [null, null, $months > 0 ? $months : null];
        }

        if ($raw !== '') {
            $months = (int) $raw;

            return [$months > 0 ? $months : null, null, null];
        }

        $rawDays = $data['duration_days'] ?? null;

        if ($rawDays !== null && $rawDays !== '') {
            $days = (int) $rawDays;

            return [null, $days > 0 ? $days : null, null];
        }

        return [null, null, null];
    }

    private static function optionalString(array $data, string $key): ?string
    {
        if (! isset($data[$key])) {
            return null;
        }

        $trimmed = trim((string) $data[$key]);

        return $trimmed === '' ? null : $trimmed;
    }
}
