<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Finance\Interface\Repositories\ITransactionCategoryRepository;
use App\Domains\Finance\Interface\Repositories\ITransactionRepository;
use App\Domains\Finance\Interface\Services\ITransactionCategoryService;
use App\Domains\Finance\Interface\Services\ITransactionService;
use App\Domains\Finance\Repositories\TransactionCategoryRepository;
use App\Domains\Finance\Repositories\TransactionRepository;
use App\Domains\Finance\Services\TransactionCategoryService;
use App\Domains\Finance\Services\TransactionService;
use Illuminate\Support\ServiceProvider;

class FinanceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ITransactionRepository::class, TransactionRepository::class);
        $this->app->bind(ITransactionCategoryRepository::class, TransactionCategoryRepository::class);
        $this->app->bind(ITransactionService::class, TransactionService::class);
        $this->app->bind(ITransactionCategoryService::class, TransactionCategoryService::class);
    }
}
