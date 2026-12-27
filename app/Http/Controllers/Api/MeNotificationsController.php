<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\Support\EncryptedId;
use App\Domains\Notifications\DTO\NotificationFilterData;
use App\Domains\Notifications\Requests\NotificationInboxRules;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use App\Http\Data\Shared\Notifications\NotificationDetailData;
use App\Http\Data\Shared\Notifications\NotificationInboxData;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Shared inbox for every panel.
 * GET/POST/DELETE /api/me/notifications.
 */
final class MeNotificationsController
{
    private const int PER_PAGE = 50;

    public function index(Request $request, NotificationService $notifications): JsonResponse
    {
        $user = $this->user($request);
        $validated = $request->validate(NotificationInboxRules::list());

        $page = $notifications->inboxPage(
            (int) $user->id,
            $this->filterData($validated),
            (int) ($validated['page'] ?? 1),
            self::PER_PAGE,
        );

        return new JsonResponse([
            'data' => NotificationInboxData::forPage($page),
            'meta' => NumberedPageMeta::make($page->total, $page->perPage, $page->page, $page->lastPage),
        ]);
    }

    public function show(Request $request, string $notification, NotificationService $notifications): JsonResponse
    {
        $user = $this->user($request);
        $record = $notifications->openForUser(EncryptedId::decode($notification), (int) $user->id);

        if ($record === null) {
            abort(403);
        }

        return new JsonResponse(['data' => NotificationDetailData::forNotification($record)]);
    }

    public function read(Request $request, NotificationService $notifications): JsonResponse
    {
        $user = $this->user($request);
        $selection = $this->selection($request);

        try {
            if ($selection instanceof NotificationFilterData) {
                $notifications->markAllAsReadFiltered((int) $user->id, $selection);
            } else {
                foreach ($selection as $id) {
                    $notifications->markAsRead($id, (int) $user->id);
                }
            }
        } catch (AuthorizationException) {
            abort(403);
        }

        return MutationResultResource::updated();
    }

    public function readAll(Request $request, NotificationService $notifications): JsonResponse
    {
        $notifications->markAllAsRead((int) $this->user($request)->id);

        return MutationResultResource::updated();
    }

    public function destroy(Request $request, NotificationService $notifications): JsonResponse
    {
        $user = $this->user($request);

        // A read only therapist reads and marks their inbox, but deletes nothing.
        abort_if($user->isTherapist() && TherapistSubscriptionGuard::isLockedOut($user), 403, TherapistSubscriptionGuard::blockedMessage());

        $selection = $this->selection($request);

        try {
            if ($selection instanceof NotificationFilterData) {
                $notifications->deleteAllFiltered((int) $user->id, $selection);
            } elseif ($selection !== []) {
                $notifications->bulkDelete($selection, (int) $user->id);
            }
        } catch (AuthorizationException) {
            abort(403);
        }

        return MutationResultResource::deleted();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * `allFiltered` (every notification matching the list filters) or the selected `ids`.
     *
     * @return NotificationFilterData|list<int>
     */
    private function selection(Request $request): NotificationFilterData|array
    {
        $validated = $request->validate(NotificationInboxRules::selection());

        if (isset($validated['allFiltered']) && is_array($validated['allFiltered'])) {
            return $this->filterData($validated['allFiltered']);
        }

        $ids = [];
        foreach ($validated['ids'] ?? [] as $encrypted) {
            if (is_string($encrypted) && $encrypted !== '') {
                $ids[] = EncryptedId::decode($encrypted);
            }
        }

        return $ids;
    }

    /**
     * A one-character search is ignored.
     *
     * @param  array<string, mixed>  $validated
     */
    private function filterData(array $validated): NotificationFilterData
    {
        $search = trim((string) ($validated['search'] ?? ''));

        return new NotificationFilterData(
            tab: (string) ($validated['tab'] ?? 'all'),
            dateRange: (string) ($validated['range'] ?? 'all_time'),
            customFrom: isset($validated['from']) ? (string) $validated['from'] : null,
            customTo: isset($validated['to']) ? (string) $validated['to'] : null,
            search: strlen($search) >= 2 ? $search : null,
        );
    }
}
