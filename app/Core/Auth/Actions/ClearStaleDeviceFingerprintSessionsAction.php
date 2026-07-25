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
    /**
     * @return int Number of fingerprints whose session_id was cleared
     */
    public function execute(?int $userId = null, ?string $exceptSessionId = null): int
    {
        $query = DeviceFingerprint::query()
            ->whereNotNull('session_id')
            ->when(
                $userId !== null,
                static fn ($q) => $q->where('user_id', $userId),
            )
            ->when(
                $exceptSessionId !== null && $exceptSessionId !== '',
                static fn ($q) => $q->where('session_id', '!=', $exceptSessionId),
            );

        $handler = $this->sessionHandler();
        $cleared = 0;

        foreach ($query->cursor() as $fingerprint) {
            $sessionId = (string) $fingerprint->session_id;

            if ($sessionId === '' || $this->sessionStillAlive($handler, $sessionId)) {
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
