<?php

declare(strict_types=1);

namespace App\Domains\Users\Observers;

use App\Domains\Users\Models\User;
use App\Domains\Users\Support\NameMetaphone;

class UserObserver
{
    public function saving(User $user): void
    {
        if (! $user->isDirty(['first_name', 'last_name']) && $user->exists) {
            return;
        }

        $user->name_metaphone = NameMetaphone::fromNames(
            (string) ($user->first_name ?? ''),
            (string) ($user->last_name ?? ''),
        );
    }
}
