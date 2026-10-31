<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Notifications;

use App\Domains\Notifications\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Thin React Batch D badge count for shell nav.
 */
final class NotificationUnreadCountController extends Controller
{
    public function __invoke(Request $request, NotificationService $notifications): JsonResponse
    {
        $userId = (int) $request->user()?->getAuthIdentifier();

        return response()->json([
            'unread_count' => $notifications->unreadCount($userId),
        ]);
    }
}
