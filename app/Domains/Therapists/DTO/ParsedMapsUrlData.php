<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

readonly class ParsedMapsUrlData
{
    public function __construct(
        public ?string $latitude = null,
        public ?string $longitude = null,
        public bool $wasParsed = false,
    ) {}

    public static function failed(): self
    {
        return new self;
    }

    public static function found(string $latitude, string $longitude): self
    {
        return new self(
            latitude: $latitude,
            longitude: $longitude,
            wasParsed: true,
        );
    }
}
