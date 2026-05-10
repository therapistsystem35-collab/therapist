<?php

declare(strict_types=1);

namespace App\Domains\Settings\Policies;

use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Users\Models\User;

class AdminSettingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, AdminSetting $setting): bool
    {
        return $user->isAdmin();
    }
}
