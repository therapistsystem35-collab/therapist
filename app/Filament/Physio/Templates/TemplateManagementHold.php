<?php

declare(strict_types=1);

namespace App\Filament\Physio\Templates;

/**
 * Temporary hold on the physio template library (list + editor) while that
 * surface is being repaired. Case and session template fill stays available.
 */
final class TemplateManagementHold
{
    public static function active(): bool
    {
        return true;
    }
}
