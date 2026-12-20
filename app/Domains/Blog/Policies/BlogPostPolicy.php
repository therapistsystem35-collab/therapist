<?php

declare(strict_types=1);

namespace App\Domains\Blog\Policies;

use App\Domains\Blog\Models\BlogPost;
use App\Domains\Users\Models\User;

final class BlogPostPolicy
{
    public function before(User $user): ?bool
    {
        return $user->isAdmin() && $user->is_active ? true : false;
    }

    public function viewAny(User $user): bool
    {
        return false;
    }

    public function view(User $user, BlogPost $post): bool
    {
        return false;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, BlogPost $post): bool
    {
        return false;
    }

    public function delete(User $user, BlogPost $post): bool
    {
        return false;
    }

    public function restore(User $user, BlogPost $post): bool
    {
        return false;
    }
}
