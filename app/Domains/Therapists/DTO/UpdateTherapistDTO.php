<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

use App\Domains\Therapists\Enums\TherapistType;

class UpdateTherapistDTO
{
    public function __construct(
        public readonly ?string $name = null,
        public readonly ?string $email = null,
        public readonly ?string $password = null,
        public readonly ?TherapistType $type = null,
        public readonly ?string $licenseNb = null,
        public readonly ?string $phone = null,
        public readonly ?string $dob = null,
        public readonly ?string $clinicAddress = null,
        public readonly ?int $planId = null,
        public readonly ?int $durationMonths = null,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            name: self::stringOrNull($data, 'name'),
            email: self::stringOrNull($data, 'email'),
            password: self::stringOrNull($data, 'password'),
            type: isset($data['type']) && $data['type'] !== ''
                ? TherapistType::from($data['type'])
                : null,
            licenseNb: self::stringOrNull($data, 'license_nb'),
            phone: self::stringOrNull($data, 'phone'),
            dob: self::stringOrNull($data, 'dob'),
            clinicAddress: self::stringOrNull($data, 'clinic_address'),
            planId: self::intOrNull($data, 'plan_id'),
            durationMonths: self::intOrNull($data, 'duration_months'),
        );
    }

    public function toArray(): array
    {
        return array_filter([
            'type' => $this->type?->value,
            'license_nb' => $this->licenseNb,
            'phone' => $this->phone,
            'dob' => $this->dob,
            'clinic_address' => $this->clinicAddress,
        ], fn ($value) => $value !== null);
    }

    private static function stringOrNull(array $data, string $key): ?string
    {
        if (! isset($data[$key])) {
            return null;
        }

        $value = $data[$key];

        return $value === '' ? null : (string) $value;
    }

    private static function intOrNull(array $data, string $key): ?int
    {
        if (! isset($data[$key]) || $data[$key] === '') {
            return null;
        }

        return (int) $data[$key];
    }
}
