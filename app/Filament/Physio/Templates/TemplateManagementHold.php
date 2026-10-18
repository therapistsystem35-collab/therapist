<?php

declare(strict_types=1);

namespace App\Filament\Physio\Templates;

/**
 * Temporary hold on the physio template library (list + editor).
 * Case and session template fill stays available either way.
 */
final class TemplateManagementHold
{
    public static function active(): bool
    {
        return false;
    }
}
