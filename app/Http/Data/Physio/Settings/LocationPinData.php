<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use App\Domains\Therapists\DTO\ParsedMapsUrlData;
use Spatie\LaravelData\Data;

/** POST /api/physio/settings/locations/pin: the coordinates read from a maps link, or null. */
final class LocationPinData extends Data
{
    public function __construct(
        public ?LocationCoordinatesData $pin,
    ) {}

    public static function forParsed(?ParsedMapsUrlData $parsed): self
    {
        return new self($parsed !== null && $parsed->wasParsed && $parsed->latitude !== null && $parsed->longitude !== null
            ? new LocationCoordinatesData(latitude: $parsed->latitude, longitude: $parsed->longitude)
            : null);
    }
}
