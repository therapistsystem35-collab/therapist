<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

use App\Domains\Therapists\Enums\TherapistType;

class UpdateTherapistDTO
{
    public function __construct(
        public readonly ?string $name = null,
        public readonly ?TherapistType $type = null,
        public readonly ?string $licenseNb = null,
        public readonly ?string $phone = null,
        public readonly ?string $dob = null,
        public readonly ?string $clinicAddress = null,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            name: $data['name'] ?? null,
            type: isset($data['type'])
                               ? TherapistType::from($data['type'])
                               : null,
            licenseNb: $data['license_nb'] ?? null,
            phone: $data['phone'] ?? null,
            dob: $data['dob'] ?? null,
            clinicAddress: $data['clinic_address'] ?? null,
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
}
