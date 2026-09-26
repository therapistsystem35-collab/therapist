<?php

declare(strict_types=1);

namespace App\Domains\CompanyExpenses\Policies;

use App\Domains\CompanyExpenses\Models\ExpenseCategory;
use App\Domains\Users\Models\User;

final class ExpenseCategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, ExpenseCategory $expenseCategory): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, ExpenseCategory $expenseCategory): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, ExpenseCategory $expenseCategory): bool
    {
        return $user->isAdmin();
    }
}
