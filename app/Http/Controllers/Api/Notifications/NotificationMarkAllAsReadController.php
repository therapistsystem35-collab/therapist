<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Notifications;

use App\Domains\Notifications\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Thin React Batch D mark-all-read.
 */
final class NotificationMarkAllAsReadController extends Controller
{
    public function __invoke(Request $request, NotificationService $notifications): JsonResponse
    {
        $userId = (int) $request->user()?->getAuthIdentifier();
        $notifications->markAllAsRead($userId);

        return response()->json([
            'ok' => true,
            'unread_count' => 0,
        ]);
    }
}
