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
     * The location form of the physio settings API; a pin may come alone.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:'.self::NAME_MIN_LENGTH, 'max:'.self::NAME_MAX_LENGTH],
            'address' => ['nullable', 'string', 'max:'.self::ADDRESS_MAX_LENGTH],
            'phone' => ['nullable', 'string', 'max:'.self::PHONE_MAX_LENGTH],
            'maps_url' => ['nullable', 'url', 'max:'.self::MAPS_URL_MAX_LENGTH],
            'latitude' => ['nullable', 'numeric', 'between:'.self::LATITUDE_MIN.','.self::LATITUDE_MAX],
            'longitude' => ['nullable', 'numeric', 'between:'.self::LONGITUDE_MIN.','.self::LONGITUDE_MAX],
            'is_default' => ['boolean'],
        ];
    }
}
