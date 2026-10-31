<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Notifications;

use App\Domains\Notifications\DTO\NotificationFilterData;
use App\Domains\Notifications\Services\NotificationService;
use App\Http\Resources\Api\NotificationInboxItemResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

/**
 * Thin React Batch D inbox list: authorize session → NotificationService.
 */
final class NotificationInboxController extends Controller
{
    private const int PER_PAGE = 20;

    public function __invoke(Request $request, NotificationService $notifications): JsonResponse
    {
        $validated = $request->validate([
            'tab' => ['sometimes', 'string', Rule::in(['all', 'unread', 'system', 'activity'])],
            'date_range' => ['sometimes', 'string', Rule::in(['all_time', 'today', 'last_7_days', 'last_30_days', 'custom'])],
            'custom_from' => ['nullable', 'date'],
            'custom_to' => ['nullable', 'date'],
            'search' => ['nullable', 'string', 'max:200'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $userId = (int) $request->user()?->getAuthIdentifier();
        $page = max(1, (int) ($validated['page'] ?? 1));
        $search = isset($validated['search']) ? trim((string) $validated['search']) : null;
        if ($search === '') {
            $search = null;
        }

        $filters = new NotificationFilterData(
            tab: (string) ($validated['tab'] ?? 'all'),
            dateRange: (string) ($validated['date_range'] ?? 'all_time'),
            customFrom: $validated['custom_from'] ?? null,
            customTo: $validated['custom_to'] ?? null,
            search: $search,
            limit: self::PER_PAGE,
            offset: ($page - 1) * self::PER_PAGE,
        );

        $items = $notifications->listForUser($userId, $filters);
        $total = $notifications->countFiltered($userId, $filters);
        $tabCounts = $notifications->countsByTab($userId, new NotificationFilterData(
            tab: 'all',
            dateRange: $filters->dateRange,
            customFrom: $filters->customFrom,
            customTo: $filters->customTo,
            search: $filters->search,
        ));

        return response()->json([
            'data' => NotificationInboxItemResource::collection($items)->resolve(),
            'meta' => [
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / self::PER_PAGE)),
                'tab_counts' => $tabCounts,
                'global_unread' => $notifications->unreadCount($userId),
            ],
        ]);
    }
}
