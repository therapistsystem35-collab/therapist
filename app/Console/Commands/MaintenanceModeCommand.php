<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Settings\Actions\SetMaintenanceModeAction;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Settings\Services\MaintenanceModeService;
use Illuminate\Console\Command;

/**
 * Safety net for an admin locked out during maintenance. Writes the same setting as
 * Admin → Settings → General, audited as settings.updated with source "artisan".
 * Never uses `php artisan down`, which would also stop the scheduler and the queue.
 */
final class MaintenanceModeCommand extends Command
{
    protected $signature = 'theralink:maintenance {state : on, off or status}';

    protected $description = 'Turns TheraLink maintenance mode on or off, or shows its status.';

    public function handle(SetMaintenanceModeAction $setMaintenanceMode, MaintenanceModeService $maintenance): int
    {
        $state = strtolower(trim((string) $this->argument('state')));

        if ($state === 'status') {
            $this->line('Maintenance mode is '.($maintenance->isOn() ? 'ON. Only admins can use TheraLink.' : 'OFF.'));

            return self::SUCCESS;
        }

        if (! in_array($state, ['on', 'off'], true)) {
            $this->error('Use one of: on, off, status.');

            return self::INVALID;
        }

        $enabled = $state === 'on';
        $changed = $setMaintenanceMode->execute($enabled, AdminSettingService::MAINTENANCE_SOURCE_ARTISAN);

        $this->info($changed
            ? 'Maintenance mode is now '.strtoupper($state).'.'
            : 'Maintenance mode was already '.strtoupper($state).'. Nothing changed.');

        return self::SUCCESS;
    }
}
