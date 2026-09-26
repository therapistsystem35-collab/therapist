<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\CompanyExpenses\Repositories\CompanyExpenseRepository;
use App\Domains\CompanyExpenses\Repositories\Contracts\ICompanyExpenseRepository;
use App\Domains\CompanyExpenses\Repositories\Contracts\IExpenseCategoryRepository;
use App\Domains\CompanyExpenses\Repositories\ExpenseCategoryRepository;
use Illuminate\Support\ServiceProvider;

class CompanyExpensesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ICompanyExpenseRepository::class, CompanyExpenseRepository::class);
        $this->app->bind(IExpenseCategoryRepository::class, ExpenseCategoryRepository::class);
    }
}
