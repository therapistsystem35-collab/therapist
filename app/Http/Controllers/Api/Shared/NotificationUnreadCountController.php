<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Shared;

use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Users\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * GET /api/{admin|physio|patient}/notifications/unread-count — the sidebar Notifications badge
 * (today: the SPA notification unread badge). Realtime updates arrive over Echo; this is the initial
 * load and the fallback refetch.
 */
final class NotificationUnreadCountController
{
    public function __invoke(Request $request, NotificationService $notifications): JsonResource
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return new JsonResource([
            'unread_count' => $notifications->unreadCount((int) $user->id),
        ]);
    }
}
