<?php

declare(strict_types=1);

namespace App\Core\Auth\Actions;

use App\Core\Auth\Models\DeviceFingerprint;
use App\Core\Auth\Models\Session;
use App\Domains\Users\Models\User;
use Illuminate\Support\Str;
use SessionHandlerInterface;

/**
 * Session-store destruction and device_fingerprints.session_id clearing.
 *
 * Cross-role security infrastructure (logout, password reset, suspend, single-
 * device revoke from Therapists/Devices). Domains must not destroy sessions
 * directly — call execute() / executeForSession() from here.
 */
final class RevokeUserSessionsAction
{
    /**
     * Delete persisted session rows for the user and clear linked device fingerprints.
     *
     * @return int Number of session rows removed
     */
    public function execute(User $user, ?string $exceptSessionId = null, bool $rotateRememberToken = false): int
    {
        $userId = (int) $user->id;

        $sessionsQuery = Session::query()->where('user_id', $userId);

        if ($exceptSessionId !== null) {
            $sessionsQuery->where('id', '!=', $exceptSessionId);
        }

        $sessionIds = $sessionsQuery->pluck('id')->all();

        if ($sessionIds !== []) {
            $handler = $this->sessionHandler();

            foreach ($sessionIds as $sessionId) {
                $handler->destroy((string) $sessionId);
            }

            DeviceFingerprint::query()
                ->whereIn('session_id', $sessionIds)
                ->update(['session_id' => null]);

            Session::query()
                ->where('user_id', $userId)
                ->when(
                    $exceptSessionId !== null,
                    static fn ($query) => $query->where('id', '!=', $exceptSessionId),
                )
                ->delete();
        }

        if ($rotateRememberToken) {
            $user->forceFill([
                'remember_token' => Str::random(60),
            ])->save();
        }

        return count($sessionIds);
    }

    /**
     * Revoke exactly one session belonging to the user, leaving every other
     * session untouched. Returns false if the session does not belong to the
     * user (idempotent no-op).
     *
     * Ownership is decided from device_fingerprints.session_id (authoritative
     * under SESSION_DRIVER=redis) and, secondarily, from the sessions table
     * shadow row. Requiring the shadow join alone hid live devices whenever
     * that row was missing or stale — the same class of bug as the
     * isRevocable list fix.
     */
    public function executeForSession(User $user, string $sessionId): bool
    {
        $userId = (int) $user->id;

        $ownedViaFingerprint = DeviceFingerprint::query()
            ->where('user_id', $userId)
            ->where('session_id', $sessionId)
            ->exists();

        $ownedViaSessionsTable = Session::query()
            ->where('user_id', $userId)
            ->where('id', $sessionId)
            ->exists();

        if (! $ownedViaFingerprint && ! $ownedViaSessionsTable) {
            return false;
        }

        $this->sessionHandler()->destroy($sessionId);

        DeviceFingerprint::query()
            ->where('user_id', $userId)
            ->where('session_id', $sessionId)
            ->update(['session_id' => null]);

        Session::query()
            ->where('user_id', $userId)
            ->where('id', $sessionId)
            ->delete();

        return true;
    }

    private function sessionHandler(): SessionHandlerInterface
    {
        return app('session')->getHandler();
    }
}
