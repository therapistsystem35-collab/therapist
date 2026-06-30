<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Storage\Interface\Repositories\IFileUsageRepository;
use App\Domains\Storage\Interface\Repositories\IStorageRepository;
use App\Domains\Storage\Interface\Services\IStorageService;
use App\Domains\Storage\Repositories\FileUsageRepository;
use App\Domains\Storage\Repositories\StorageRepository;
use App\Domains\Storage\Services\StorageService;
use Illuminate\Support\ServiceProvider;

class StorageServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IStorageRepository::class, StorageRepository::class);

        $this->app->bind(IFileUsageRepository::class, FileUsageRepository::class);

        $this->app->bind(IStorageService::class, StorageService::class);
    }
}
