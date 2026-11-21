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

        // WhatsApp goes on the whatsapp-otp queue (the job's constructor), so the shared budget can
        // hold it there. Email still runs right after the response.
        if ($channel === 'whatsapp') {
            DispatchAccountLockoutNotificationJob::dispatch((int) $user->id, $channel, trim((string) ($user->phone ?? '')));

            return;
        }

        DispatchAccountLockoutNotificationJob::dispatch((int) $user->id, $channel, null)->afterResponse();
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
