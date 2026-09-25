<?php

declare(strict_types=1);

namespace App\Domains\Templates\Policies;

use App\Domains\Templates\Models\Template;
use App\Domains\Users\Models\User;

class TemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Template $template): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Template $template): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Template $template): bool
    {
        return $user->isAdmin();
    }
}
