<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

readonly class UpsertTherapistLocationData
{
    public function __construct(
        public int $therapistProfileId,
        public string $name,
        public ?string $address = null,
        public ?string $phone = null,
        public bool $isDefault = false,
        public ?string $mapsUrl = null,
        public ?int $locationId = null,
        public ?string $latitude = null,
        public ?string $longitude = null,
    ) {}
}
