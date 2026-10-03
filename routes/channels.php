<?php

declare(strict_types=1);

use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Domains.Users.Models.User.{id}', function (User $user, int|string $id): bool {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('online', function (User $user): array|false {
    // user_info only — presence membership key is getAuthIdentifierForBroadcasting().
    return [
        'role' => $user->role->value,
    ];
});
