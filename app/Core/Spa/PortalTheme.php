<?php

declare(strict_types=1);

namespace App\Core\Spa;

use App\Domains\Users\Models\User;

/**
 * The stored panel theme a host document starts with (html[data-theme]) and the favicons
 * boot.ts swaps per theme. Each panel reads the user's saved theme (Admin: users.admin_panel_theme).
 */
final class PortalTheme
{
    public const array PANEL_THEMES = ['colored', 'white', 'dark'];

    private const array PATIENT_THEMES = ['colored', 'white', 'dark', 'system', 'light'];

    public static function for(string $panel, ?User $user): string
    {
        return match ($panel) {
            'physio' => self::allowed($user?->therapistProfile?->panel_theme, self::PANEL_THEMES),
            'patient' => self::allowed($user?->patient?->panel_theme, self::PATIENT_THEMES),
            'admin' => self::allowed($user?->admin_panel_theme, self::PANEL_THEMES),
            default => 'light',
        };
    }

    /**
     * @return array{light: string, dark: string}|null
     */
    public static function favicons(string $panel): ?array
    {
        if (! in_array($panel, ['physio', 'patient'], true)) {
            return null;
        }

        return [
            'light' => self::versionedAsset('Images/black icon.png'),
            'dark' => self::versionedAsset('Images/white icon.png'),
        ];
    }

    public static function versionedAsset(string $asset): string
    {
        $path = public_path($asset);

        return asset($asset).(is_file($path) ? '?v='.filemtime($path) : '');
    }

    /**
     * @param  list<string>  $themes
     */
    private static function allowed(mixed $stored, array $themes): string
    {
        $theme = strtolower(trim((string) ($stored ?? 'colored')));

        return in_array($theme, $themes, true) ? $theme : 'colored';
    }
}
