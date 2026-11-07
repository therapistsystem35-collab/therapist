<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin\Support;

use App\Domains\Users\Models\User;

/**
 * The signed-in admin. The `/api/admin` routes already require the admin role; this repeats it for
 * controllers that act as the admin, so a route moved out of that group still answers 403.
 */
final class AdminRecords
{
    /** The signed-in admin; 403 for anyone else. */
    public static function admin(): User
    {
        $user = request()->user();
        abort_unless($user instanceof User && $user->isAdmin(), 403);

        return $user;
    }
}
