<?php

declare(strict_types=1);

namespace App\Core\Auth\Support;

/**
 * Big-bang panel entry flip: auth homes and Filament panel roots → `/app/{role}`.
 * Deep Filament URLs stay for Partial / not-yet-migrated surfaces until Phase 5.
 */
final class SpaPanelCutover
{
    public static function enabled(): bool
    {
        // Phase 5: Filament panels removed — SPA is the only panel entry.
        return true;
    }

    public static function adminHome(): string
    {
        return '/app/admin';
    }

    public static function physioHome(): string
    {
        return '/app/physio';
    }

    public static function patientHome(): string
    {
        return '/app/patient';
    }

    public static function physioSubscriptionHome(): string
    {
        return '/app/physio/subscription';
    }

    /**
     * Legacy Filament panel roots (exact path, no trailing segments).
     *
     * @return list<string>
     */
    public static function filamentPanelRoots(): array
    {
        return [
            'admin-dashboard',
            'physio-dashboard',
            'patient-dashboard',
        ];
    }
}
