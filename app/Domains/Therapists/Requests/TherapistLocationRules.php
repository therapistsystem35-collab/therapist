<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Requests;

final class TherapistLocationRules
{
    public const NAME_MIN_LENGTH = 2;

    public const NAME_MAX_LENGTH = 120;

    public const ADDRESS_MAX_LENGTH = 500;

    public const PHONE_MAX_LENGTH = 40;

    public const MAPS_URL_MAX_LENGTH = 2048;

    public const LATITUDE_MIN = -90;

    public const LATITUDE_MAX = 90;

    public const LONGITUDE_MIN = -180;

    public const LONGITUDE_MAX = 180;

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function locationRules(): array
    {
        return [
            'formLocation.name' => ['required', 'string', 'min:'.self::NAME_MIN_LENGTH, 'max:'.self::NAME_MAX_LENGTH],
            'formLocation.address' => ['nullable', 'string', 'max:'.self::ADDRESS_MAX_LENGTH],
            'formLocation.phone' => ['nullable', 'string', 'max:'.self::PHONE_MAX_LENGTH],
            'formLocation.maps_url' => ['nullable', 'url', 'max:'.self::MAPS_URL_MAX_LENGTH],
            ...self::coordinateRules('formLocation'),
            'formLocation.is_default' => ['boolean'],
        ];
    }

    /**
     * The location form of the physio settings API (flat field names; a pin may come alone).
     *
     * @return array<string, array<int, mixed>>
     */
    public static function apiRules(): array
    {
        $rules = self::locationRules();

        return [
            'name' => $rules['formLocation.name'],
            'address' => $rules['formLocation.address'],
            'phone' => $rules['formLocation.phone'],
            'maps_url' => $rules['formLocation.maps_url'],
            'latitude' => ['nullable', 'numeric', 'between:'.self::LATITUDE_MIN.','.self::LATITUDE_MAX],
            'longitude' => ['nullable', 'numeric', 'between:'.self::LONGITUDE_MIN.','.self::LONGITUDE_MAX],
            'is_default' => ['boolean'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function previewLocationRules(): array
    {
        return [
            'formPreviewLocation.address' => ['nullable', 'string', 'max:'.self::ADDRESS_MAX_LENGTH],
            'formPreviewLocation.phone' => ['nullable', 'string', 'max:'.self::PHONE_MAX_LENGTH],
            'formPreviewLocation.maps_url' => ['nullable', 'url', 'max:'.self::MAPS_URL_MAX_LENGTH],
        ];
    }

    /**
     * A pin is a pair: one coordinate without the other is rejected.
     *
     * @return array<string, array<int, mixed>>
     */
    private static function coordinateRules(string $prefix): array
    {
        return [
            $prefix.'.latitude' => [
                'nullable',
                'numeric',
                'between:'.self::LATITUDE_MIN.','.self::LATITUDE_MAX,
                'required_with:'.$prefix.'.longitude',
            ],
            $prefix.'.longitude' => [
                'nullable',
                'numeric',
                'between:'.self::LONGITUDE_MIN.','.self::LONGITUDE_MAX,
                'required_with:'.$prefix.'.latitude',
            ],
        ];
    }
}
