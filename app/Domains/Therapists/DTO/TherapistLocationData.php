<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

readonly class TherapistLocationData
{
    public function __construct(
        public string $name,
        public ?string $address,
        public ?string $phone,
        public bool $isDefault,
        public ?string $mapsUrl = null,
        public ?string $latitude = null,
        public ?string $longitude = null,
    ) {}
}
