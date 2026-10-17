<?php

declare(strict_types=1);

namespace App\Domains\Blog\Policies;

use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Users\Models\User;

final class BlogCategoryPolicy
{
    public function before(User $user): ?bool
    {
        return $user->isAdmin() && $user->is_active ? true : false;
    }

    public function viewAny(User $user): bool
    {
        return false;
    }

    public function view(User $user, BlogCategory $category): bool
    {
        return false;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, BlogCategory $category): bool
    {
        return false;
    }

    public function delete(User $user, BlogCategory $category): bool
    {
        return false;
    }
}
