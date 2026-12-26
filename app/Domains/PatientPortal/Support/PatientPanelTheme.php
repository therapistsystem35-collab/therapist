<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Support;

/**
 * The patient panel theme. `light` is stored as `white`; anything unknown reads as `colored`.
 */
final class PatientPanelTheme
{
    /** @var list<string> */
    public const array ALLOWED = ['colored', 'white', 'dark', 'system', 'light'];

    public static function stored(string $theme): string
    {
        return $theme === 'light' ? 'white' : $theme;
    }

    public static function preference(string $stored): string
    {
        return match (strtolower(trim($stored))) {
            'white', 'light' => 'light',
            'dark' => 'dark',
            'system' => 'system',
            default => 'colored',
        };
    }
}
