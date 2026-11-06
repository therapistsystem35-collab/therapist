<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Settings;

use App\Domains\Therapists\DTO\ParsedMapsUrlData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The map pin read from a Google Maps link: `{pin: {latitude, longitude}}`, or `{pin: null}` when the
 * link has none (or was not read).
 */
final class LocationPinResource extends JsonResource
{
    public function __construct(?ParsedMapsUrlData $parsed)
    {
        parent::__construct(['pin' => $parsed !== null && $parsed->wasParsed && $parsed->latitude !== null && $parsed->longitude !== null
            ? ['latitude' => $parsed->latitude, 'longitude' => $parsed->longitude]
            : null]);
    }

    /**
     * @return array{pin: array{latitude: string, longitude: string}|null}
     */
    public function toArray(Request $request): array
    {
        /** @var array{pin: array{latitude: string, longitude: string}|null} $pin */
        $pin = $this->resource;

        return $pin;
    }
}
