<?php

declare(strict_types=1);

namespace App\Core\Auth\Listeners;

use App\Domains\Users\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\DB;

/**
 * When sessions live in Redis, Laravel does not populate the `sessions` table.
 * Index the active session id + user_id so RevokeUserSessionsAction can locate
 * and destroy live Redis payloads.
 */
final class IndexAuthenticatedSessionForRevocationListener
{
    public function handle(Login $event): void
    {
        if (config('session.driver') !== 'redis') {
            return;
        }

        if (! $event->user instanceof User) {
            return;
        }

        $sessionId = session()->getId();

        if ($sessionId === '') {
            return;
        }

        DB::table('sessions')->updateOrInsert(
            ['id' => $sessionId],
            [
                'user_id' => (int) $event->user->id,
                'ip_address' => request()->ip(),
                'user_agent' => substr((string) request()->userAgent(), 0, 500),
                'payload' => '',
                'last_activity' => now()->timestamp,
            ],
        );
    }
}
