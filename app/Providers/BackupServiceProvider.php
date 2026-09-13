<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Backups\Console\RunDatabaseBackupCommand;
use Illuminate\Support\ServiceProvider;

final class BackupServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                RunDatabaseBackupCommand::class,
            ]);
        }
    }
}
