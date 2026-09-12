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
            'formLocation.is_default' => ['boolean'],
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
}
