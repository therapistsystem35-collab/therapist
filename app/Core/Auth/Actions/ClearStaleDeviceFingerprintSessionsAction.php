<?php

declare(strict_types=1);

namespace App\Core\Auth\Actions;

use App\Core\Auth\Models\DeviceFingerprint;
use App\Core\Auth\Models\Session;
use SessionHandlerInterface;

/**
 * Clears device_fingerprints.session_id when the backing session store no
 * longer has that id (Redis TTL expiry, database GC, etc.). Without this,
 * idle-expired sessions keep looking "Active" and occupy max-device slots.
 */
final class ClearStaleDeviceFingerprintSessionsAction
{
    /** Soft cap for the scheduled global sweep (every 15 minutes). */
    public const int MAX_PER_SCHEDULED_RUN = 500;

    /**
     * @return int Number of fingerprints whose session_id was cleared
     */
    public function execute(?int $userId = null, ?string $exceptSessionId = null): int
    {
        $scheduledSweep = $userId === null;
        $lifetimeSeconds = max(60, (int) config('session.lifetime') * 60);
        $staleBefore = now()->subSeconds($lifetimeSeconds);

        $query = DeviceFingerprint::query()
            ->whereNotNull('session_id')
            ->when(
                $userId !== null,
                static fn ($q) => $q->where('user_id', $userId),
            )
            ->when(
                $exceptSessionId !== null && $exceptSessionId !== '',
                static fn ($q) => $q->where('session_id', '!=', $exceptSessionId),
            )
            ->when(
                $scheduledSweep,
                static fn ($q) => $q
                    ->where(function ($inner) use ($staleBefore): void {
                        $inner->whereNull('last_seen_at')
                            ->orWhere('last_seen_at', '<', $staleBefore);
                    })
                    ->orderBy('last_seen_at')
                    ->limit(self::MAX_PER_SCHEDULED_RUN),
            );

        $useDatabaseSessions = config('session.driver') === 'database';

        if ($useDatabaseSessions) {
            $query->whereNotIn(
                'session_id',
                Session::query()->select('id'),
            );
        }

        $handler = $useDatabaseSessions ? null : $this->sessionHandler();
        $cleared = 0;

        foreach ($query->cursor() as $fingerprint) {
            $sessionId = (string) $fingerprint->session_id;

            if ($sessionId === '') {
                continue;
            }

            if ($handler !== null && $this->sessionStillAlive($handler, $sessionId)) {
                continue;
            }

            DeviceFingerprint::clearSession($sessionId);

            Session::query()->where('id', $sessionId)->delete();

            $cleared++;
        }

        return $cleared;
    }

    private function sessionStillAlive(SessionHandlerInterface $handler, string $sessionId): bool
    {
        return $handler->read($sessionId) !== '';
    }

    private function sessionHandler(): SessionHandlerInterface
    {
        return app('session')->getHandler();
    }
}
