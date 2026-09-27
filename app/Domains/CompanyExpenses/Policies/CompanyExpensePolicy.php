<?php

declare(strict_types=1);

namespace App\Domains\CompanyExpenses\Policies;

use App\Domains\CompanyExpenses\Models\CompanyExpense;
use App\Domains\Users\Models\User;

final class CompanyExpensePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, CompanyExpense $companyExpense): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, CompanyExpense $companyExpense): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, CompanyExpense $companyExpense): bool
    {
        return $user->isAdmin();
    }
}
