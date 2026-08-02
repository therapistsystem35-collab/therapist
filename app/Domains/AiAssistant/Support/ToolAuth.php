<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use App\Domains\Users\Models\User;

/**
 * Auth gate for Database tools (Phase C).
 */
final class ToolAuth
{
    public static function assertActivePhysio(int $therapistId): void
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            throw new ToolAuthorizationException;
        }

        if (! $user->isPhysioTherapist() || ! (bool) $user->is_active) {
            throw new ToolAuthorizationException;
        }

        if ((int) $user->id !== $therapistId) {
            throw new ToolAuthorizationException;
        }
    }
}
