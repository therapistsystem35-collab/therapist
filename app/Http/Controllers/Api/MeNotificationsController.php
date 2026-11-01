<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\Support\EncryptedId;
use App\Domains\Notifications\DTO\NotificationFilterData;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Presenters\NotificationPresenter;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Notifications\Support\ExportReadyDownloadGate;
use App\Domains\Users\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Shared inbox (Filament Shared/Pages/BaseNotificationsPage) for every panel.
 * GET/POST/DELETE /api/me/notifications.
 */
final class MeNotificationsController
{
    private const int PER_PAGE = 50;

    /** @var list<string> */
    private const array TABS = ['all', 'unread', 'system', 'activity'];

    /** @var list<string> */
    private const array RANGES = ['today', 'this_week', 'this_month', 'all_time', 'custom'];

    public function index(Request $request, NotificationService $notifications): JsonResponse
    {
        $user = $this->user($request);
        $filters = $this->filters($request, withPage: true);
        $total = $notifications->countFiltered($user->id, $filters);
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, (int) $request->integer('page', 1)), $lastPage);

        $rows = $notifications->listForUser($user->id, new NotificationFilterData(
            tab: $filters->tab,
            dateRange: $filters->dateRange,
            customFrom: $filters->customFrom,
            customTo: $filters->customTo,
            search: $filters->search,
            limit: self::PER_PAGE,
            offset: ($page - 1) * self::PER_PAGE,
        ));

        return response()->json([
            'data' => [
                'rows' => $rows->map(fn (Notification $notification): array => $this->row($notification))->all(),
                'total' => $total,
                'page' => $page,
                'lastPage' => $lastPage,
                'counts' => $notifications->countsByTab($user->id, new NotificationFilterData(
                    tab: 'all',
                    dateRange: $filters->dateRange,
                    customFrom: $filters->customFrom,
                    customTo: $filters->customTo,
                    search: $filters->search,
                )),
                'globalUnread' => $notifications->unreadCount($user->id),
            ],
        ]);
    }

    public function show(Request $request, string $notification, NotificationService $notifications): JsonResponse
    {
        $user = $this->user($request);
        $id = EncryptedId::decode($notification);
        $record = $notifications->findForUser($id, $user->id);

        if ($record === null) {
            abort(403);
        }

        $downloadUrl = ExportReadyDownloadGate::actionUrl($record);

        if (NotificationPresenter::isUnread($record)) {
            $notifications->markAsRead($id, $user->id);
            $record = $notifications->findForUser($id, $user->id) ?? $record;
        }

        $actionUrl = $record->metadata['action_url'] ?? null;
        $actionUrl = is_string($actionUrl) && trim($actionUrl) !== '' ? $actionUrl : null;
        $expiresAt = $record->metadata['action_expires_at'] ?? null;
        $actionExpired = $actionUrl !== null
            && is_string($expiresAt)
            && $expiresAt !== ''
            && Carbon::parse($expiresAt)->isPast();

        return response()->json([
            'data' => [
                'notification' => [
                    'id' => EncryptedId::encode((int) $record->id),
                    'title' => (string) $record->title,
                    'body' => NotificationPresenter::body($record),
                    'subtitle' => $record->created_at?->format('M d, Y · g:i A') ?? '',
                    'type' => (string) $record->type,
                ],
                'downloadUrl' => $downloadUrl,
                'actionUrl' => $actionUrl,
                'actionExpired' => $actionExpired,
            ],
        ]);
    }

    public function read(Request $request, NotificationService $notifications): Response
    {
        $user = $this->user($request);
        $payload = $this->mutationPayload($request);

        try {
            if ($payload['filters'] instanceof NotificationFilterData) {
                $notifications->markAllAsReadFiltered($user->id, $payload['filters']);
            } else {
                foreach ($payload['ids'] as $id) {
                    $notifications->markAsRead($id, $user->id);
                }
            }
        } catch (AuthorizationException) {
            abort(403);
        }

        return response()->noContent();
    }

    public function readAll(Request $request, NotificationService $notifications): Response
    {
        $notifications->markAllAsRead($this->user($request)->id);

        return response()->noContent();
    }

    public function destroy(Request $request, NotificationService $notifications): Response
    {
        $user = $this->user($request);
        $payload = $this->mutationPayload($request);

        try {
            if ($payload['filters'] instanceof NotificationFilterData) {
                $notifications->deleteAllFiltered($user->id, $payload['filters']);
            } elseif ($payload['ids'] !== []) {
                $notifications->bulkDelete($payload['ids'], $user->id);
            }
        } catch (AuthorizationException) {
            abort(403);
        }

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function filters(Request $request, bool $withPage): NotificationFilterData
    {
        $rules = [
            'tab' => ['sometimes', 'string', Rule::in(self::TABS)],
            'range' => ['sometimes', 'string', Rule::in(self::RANGES)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'search' => ['nullable', 'string', 'max:200'],
        ];

        if ($withPage) {
            $rules['page'] = ['sometimes', 'integer', 'min:1'];
        }

        $validated = $request->validate($rules);
        $search = trim((string) ($validated['search'] ?? ''));

        return new NotificationFilterData(
            tab: (string) ($validated['tab'] ?? 'all'),
            dateRange: (string) ($validated['range'] ?? 'all_time'),
            customFrom: isset($validated['from']) ? (string) $validated['from'] : null,
            customTo: isset($validated['to']) ? (string) $validated['to'] : null,
            search: strlen($search) >= 2 ? $search : null,
        );
    }

    /**
     * @return array{filters: NotificationFilterData|null, ids: list<int>}
     */
    private function mutationPayload(Request $request): array
    {
        $validated = $request->validate([
            'ids' => ['sometimes', 'array'],
            'ids.*' => ['string'],
            'allFiltered' => ['sometimes', 'array'],
            'allFiltered.tab' => ['sometimes', 'string', Rule::in(self::TABS)],
            'allFiltered.range' => ['sometimes', 'string', Rule::in(self::RANGES)],
            'allFiltered.from' => ['nullable', 'date'],
            'allFiltered.to' => ['nullable', 'date'],
            'allFiltered.search' => ['nullable', 'string', 'max:200'],
        ]);

        if (isset($validated['allFiltered']) && is_array($validated['allFiltered'])) {
            $search = trim((string) ($validated['allFiltered']['search'] ?? ''));

            return [
                'filters' => new NotificationFilterData(
                    tab: (string) ($validated['allFiltered']['tab'] ?? 'all'),
                    dateRange: (string) ($validated['allFiltered']['range'] ?? 'all_time'),
                    customFrom: isset($validated['allFiltered']['from']) ? (string) $validated['allFiltered']['from'] : null,
                    customTo: isset($validated['allFiltered']['to']) ? (string) $validated['allFiltered']['to'] : null,
                    search: strlen($search) >= 2 ? $search : null,
                ),
                'ids' => [],
            ];
        }

        $ids = [];
        foreach ($validated['ids'] ?? [] as $encrypted) {
            if (is_string($encrypted) && $encrypted !== '') {
                $ids[] = EncryptedId::decode($encrypted);
            }
        }

        return ['filters' => null, 'ids' => $ids];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Notification $notification): array
    {
        $created = $notification->created_at ?? now();
        $type = (string) $notification->type;

        if ($created->isToday()) {
            $dateLabel = $created->format('g:i A');
            $group = 'TODAY';
        } elseif ($created->isCurrentWeek()) {
            $dateLabel = $created->isCurrentYear() ? $created->format('M j') : $created->format('M j, Y');
            $group = 'THIS WEEK';
        } elseif ($created->isCurrentYear()) {
            $dateLabel = $created->format('M j');
            $group = 'EARLIER';
        } else {
            $dateLabel = $created->format('M j, Y');
            $group = 'EARLIER';
        }

        return [
            'id' => EncryptedId::encode((int) $notification->id),
            'title' => (string) $notification->title,
            'preview' => NotificationPresenter::body($notification),
            'from' => NotificationPresenter::senderName($notification),
            'type' => $type,
            'unread' => NotificationPresenter::isUnread($notification),
            'createdAt' => $created->toIso8601String(),
            'dateLabel' => $dateLabel,
            'fullDate' => $created->format('M d, Y g:i A'),
            'group' => $group,
            'exportReady' => $type === SystemNotificationType::EXPORT_READY->value,
            'exportFailed' => $type === SystemNotificationType::EXPORT_FAILED->value,
        ];
    }
}
