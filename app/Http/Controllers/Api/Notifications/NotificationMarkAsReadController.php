<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Notifications;

use App\Domains\Notifications\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Thin React Batch D mark-one-read.
 */
final class NotificationMarkAsReadController extends Controller
{
    public function __invoke(
        Request $request,
        int $notification,
        NotificationService $notifications,
    ): JsonResponse {
        $userId = (int) $request->user()?->getAuthIdentifier();
        $notifications->markAsRead($notification, $userId);

        return response()->json([
            'ok' => true,
            'unread_count' => $notifications->unreadCount($userId),
        ]);
    }
}
