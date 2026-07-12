<?php

declare(strict_types=1);

namespace App\Core\Auth\Actions;

use App\Core\Auth\Jobs\DispatchAccountLockoutNotificationJob;
use App\Domains\Users\Models\User;

final class NotifyAccountLockoutAction
{
    public function execute(User $user): void
    {
        $channel = $this->resolveChannel($user);

        if ($channel === null) {
            return;
        }

        DispatchAccountLockoutNotificationJob::dispatch(
            (int) $user->id,
            $channel,
            $channel === 'whatsapp' ? trim((string) ($user->phone ?? '')) : null,
        )->afterResponse();
    }

    private function resolveChannel(User $user): ?string
    {
        if (filled($user->email)) {
            return 'email';
        }

        if (filled($user->phone)) {
            return 'whatsapp';
        }

        return null;
    }
}
