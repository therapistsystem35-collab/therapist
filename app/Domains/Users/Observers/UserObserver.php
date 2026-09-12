<?php

declare(strict_types=1);

namespace App\Domains\Users\Observers;

use App\Domains\Users\Models\User;
use App\Domains\Users\Support\NameMetaphone;
use App\Domains\Users\Support\UserPhoneNormalized;

/**
 * Pure persistence-tier indexing observer.
 * Contains ZERO domain/business logic — only synchronizes derived database
 * search indexes (phone_normalized, name_metaphone) at the model saving boundary.
 */
final class UserObserver
{
    public function saving(User $user): void
    {
        if ($user->isDirty('phone')) {
            $raw = $user->phone;
            $user->phone_normalized = ($raw === null || trim((string) $raw) === '')
                ? null
                : UserPhoneNormalized::fromRawPhone((string) $raw);
        }

        if ($user->isDirty(['first_name', 'last_name']) || ! $user->exists) {
            $user->name_metaphone = NameMetaphone::fromNames(
                (string) ($user->first_name ?? ''),
                (string) ($user->last_name ?? ''),
            );
        }
    }
}
