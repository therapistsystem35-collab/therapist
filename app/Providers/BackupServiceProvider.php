<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Backups\Console\RunDatabaseBackupCommand;
use App\Domains\Backups\Repositories\BackupRepository;
use App\Domains\Backups\Repositories\BackupRepositoryInterface;
use App\Domains\Backups\Services\DatabaseDumpService;
use App\Domains\Backups\Services\DatabaseDumpServiceInterface;
use Illuminate\Support\ServiceProvider;

final class BackupServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(DatabaseDumpServiceInterface::class, DatabaseDumpService::class);
        $this->app->bind(BackupRepositoryInterface::class, BackupRepository::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                RunDatabaseBackupCommand::class,
            ]);
        }
    }
}
