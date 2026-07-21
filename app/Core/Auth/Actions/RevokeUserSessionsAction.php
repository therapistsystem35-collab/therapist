<?php

declare(strict_types=1);

namespace App\Core\Auth\Actions;

use App\Core\Auth\Models\DeviceFingerprint;
use App\Core\Auth\Models\Session;
use App\Domains\Users\Models\User;
use Illuminate\Support\Str;
use SessionHandlerInterface;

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

    private function sessionHandler(): SessionHandlerInterface
    {
        return app('session')->getHandler();
    }
}
