<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Policies;

use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use App\Domains\Users\Models\User;

class AddonCatalogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, AddonCatalog $addon): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, AddonCatalog $addon): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, AddonCatalog $addon): bool
    {
        return $user->isAdmin();
    }
}
