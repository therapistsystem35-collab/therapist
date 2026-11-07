<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Services;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\DTO\CreateNotificationData;
use App\Domains\Notifications\DTO\NotificationFilterData;
use App\Domains\Notifications\DTO\NotificationInboxPageData;
use App\Domains\Notifications\Enums\BroadcastAudience;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Presenters\NotificationPresenter;
use App\Domains\Notifications\Repositories\NotificationRepository;
use App\Domains\Notifications\Routing\NotificationRouter;
use App\Domains\Notifications\Support\NotificationInboxRealtime;
use App\Domains\Notifications\Support\NotificationUnreadCountCache;
use App\Domains\Notifications\Support\NotificationVisibleUserResolver;
use App\Domains\Subscriptions\Repositories\SubscriptionRepository;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use InvalidArgumentException;

final class NotificationService
{
    public function __construct(
        private readonly NotificationRepository $repository,
        private readonly NotificationRouter $router,
        private readonly NotificationVisibleUserResolver $visibleUserResolver,
        private readonly SubscriptionRepository $subscriptionRepository,
        private readonly NotificationInboxRealtime $inboxRealtime,
    ) {}

    public function notify(NotifiableEvent $event): void
    {
        foreach ($this->router->resolve($event) as $notificationData) {
            $this->create($notificationData);
        }
    }

    /**
     * Persist one inbox row and publish the realtime created signal.
     */
    public function create(CreateNotificationData $data): Notification
    {
        $notification = $this->repository->create($data);
        $this->inboxRealtime->publishCreated($notification);

        return $notification;
    }

    public function resolveBroadcastRecipientIds(
        BroadcastAudience $audience,
        array $specificUserIds = [],
        ?int $subscriptionPlanId = null,
    ): array {
        if ($audience === BroadcastAudience::SpecificUser) {
            $requested = collect($specificUserIds)
                ->map(static fn (mixed $id): int => (int) $id)
                ->filter(static fn (int $id): bool => $id > 0)
                ->unique()
                ->values()
                ->all();

            if ($requested === []) {
                throw new InvalidArgumentException(
                    'At least one specific user id is required for Specific User broadcasts.',
                );
            }

            $existing = User::query()
                ->whereIn('id', $requested)
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            $existingLookup = array_flip($existing);

            /** @var list<int> */
            return array_values(array_filter(
                $requested,
                static fn (int $id): bool => isset($existingLookup[$id]),
            ));
        }

        if ($audience === BroadcastAudience::TherapistsByPlan) {
            if ($subscriptionPlanId === null || $subscriptionPlanId <= 0) {
                throw new InvalidArgumentException(
                    'A subscription plan is required for Therapists by plan broadcasts.',
                );
            }

            $therapistIds = $this->subscriptionRepository
                ->findTherapistUserIdsWithCurrentPlan($subscriptionPlanId);

            if ($therapistIds === []) {
                return [];
            }

            /** @var list<int> */
            return User::query()
                ->whereIn('id', $therapistIds)
                ->where('role', UserRole::Therapist->value)
                ->where('is_active', true)
                ->whereNull('blocked_at')
                ->orderBy('id')
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->values()
                ->all();
        }

        $query = User::query()
            ->where('is_active', true)
            ->whereNull('blocked_at');

        match ($audience) {
            BroadcastAudience::AllUsers => $query->where('role', '!=', UserRole::Admin->value),
            BroadcastAudience::AllTherapists => $query->where('role', UserRole::Therapist->value),
            BroadcastAudience::AllPatients => $query->where('role', UserRole::Patient->value),
            BroadcastAudience::SpecificUser, BroadcastAudience::TherapistsByPlan => null,
        };

        /** @var list<int> */
        return $query
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }

    public function searchBroadcastUsers(string $term, int $limit = 8, array $excludeUserIds = []): array
    {
        $term = trim($term);

        if ($term === '' || $limit <= 0) {
            return [];
        }

        $limit = min($limit, 8);
        $like = '%'.mb_strtolower($term).'%';
        $phoneLike = '%'.$term.'%';
        $exclude = collect($excludeUserIds)
            ->map(static fn (mixed $id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        $query = User::query()
            ->where('is_active', true)
            ->whereNull('blocked_at')
            ->where(function ($q) use ($like, $phoneLike): void {
                $q->whereRaw('LOWER(first_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(last_name) LIKE ?', [$like])
                    ->orWhereRaw("LOWER(CONCAT(first_name, ' ', last_name)) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(email, '')) LIKE ?", [$like])
                    ->orWhere('phone', 'like', $phoneLike);
            });

        if ($exclude !== []) {
            $query->whereNotIn('id', $exclude);
        }

        $rows = $query
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->limit($limit)
            ->get(['id', 'first_name', 'last_name', 'phone', 'email', 'role']);

        return $rows
            ->map(static function (User $user): array {
                $name = trim($user?->fullName() ?? '');
                $role = $user->role instanceof UserRole ? $user->role->value : (string) $user->role;
                $phone = $user->phone !== null && $user->phone !== '' ? (string) $user->phone : null;
                $email = $user->email !== null && $user->email !== '' ? (string) $user->email : null;
                $meta = array_values(array_filter([$role, $phone, $email]));

                return [
                    'id' => (int) $user->id,
                    'name' => $name !== '' ? $name : 'User #'.$user->id,
                    'role' => $role,
                    'phone' => $phone,
                    'email' => $email,
                    'label' => ($name !== '' ? $name : 'User #'.$user->id)
                        .($meta !== [] ? ' · '.implode(' · ', $meta) : ''),
                ];
            })
            ->values()
            ->all();
    }

    public function findBroadcastSelectableUser(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $user = User::query()
            ->whereKey($userId)
            ->where('is_active', true)
            ->whereNull('blocked_at')
            ->first(['id', 'first_name', 'last_name', 'phone', 'email', 'role']);

        if ($user === null) {
            return null;
        }

        $name = trim($user?->fullName() ?? '');
        $role = $user->role instanceof UserRole ? $user->role->value : (string) $user->role;
        $phone = $user->phone !== null && $user->phone !== '' ? (string) $user->phone : null;
        $email = $user->email !== null && $user->email !== '' ? (string) $user->email : null;
        $meta = array_values(array_filter([$role, $phone, $email]));

        return [
            'id' => (int) $user->id,
            'name' => $name !== '' ? $name : 'User #'.$user->id,
            'role' => $role,
            'phone' => $phone,
            'email' => $email,
            'label' => ($name !== '' ? $name : 'User #'.$user->id)
                .($meta !== [] ? ' · '.implode(' · ', $meta) : ''),
        ];
    }

    public function visibleUserIdsFor(int $userId): array
    {
        return $this->visibleUserResolver->resolveForUser($userId);
    }

    public function markAsRead(int $notificationId, int $userId): void
    {
        $userIds = $this->visibleUserIdsFor($userId);

        if ($this->repository->findForUsers($notificationId, $userIds) === null) {
            throw new AuthorizationException('You are not allowed to mark this notification as read.');
        }

        $this->repository->markAsReadForUsers($notificationId, $userIds);
        $this->inboxRealtime->publishCountForUser($userId);
    }

    public function findForUser(int $notificationId, int $userId): ?Notification
    {
        return $this->repository->findForUsers($notificationId, $this->visibleUserIdsFor($userId));
    }

    /**
     * The notification as the user opens it: marked read first when it was unread. Null when it is not in the user's inbox.
     */
    public function openForUser(int $notificationId, int $userId): ?Notification
    {
        $record = $this->findForUser($notificationId, $userId);

        if ($record === null || ! NotificationPresenter::isUnread($record)) {
            return $record;
        }

        $this->markAsRead($notificationId, $userId);

        return $this->findForUser($notificationId, $userId) ?? $record;
    }

    /**
     * One inbox page; a page past the end shows the last one. `$filters` limit and offset are ignored.
     */
    public function inboxPage(int $userId, NotificationFilterData $filters, int $page, int $perPage): NotificationInboxPageData
    {
        $total = $this->countFiltered($userId, $filters);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $lastPage);

        $rows = $this->listForUser($userId, new NotificationFilterData(
            tab: $filters->tab,
            dateRange: $filters->dateRange,
            customFrom: $filters->customFrom,
            customTo: $filters->customTo,
            search: $filters->search,
            limit: $perPage,
            offset: ($page - 1) * $perPage,
        ));

        $counts = $this->countsByTab($userId, new NotificationFilterData(
            tab: 'all',
            dateRange: $filters->dateRange,
            customFrom: $filters->customFrom,
            customTo: $filters->customTo,
            search: $filters->search,
        ));

        return new NotificationInboxPageData(
            rows: $rows,
            total: $total,
            page: $page,
            perPage: $perPage,
            lastPage: $lastPage,
            counts: $counts,
            globalUnread: $this->unreadCount($userId),
        );
    }

    public function markAllAsRead(int $userId): void
    {
        $this->repository->markAllAsReadForUsers($this->visibleUserIdsFor($userId));
        $this->inboxRealtime->publishCountForUser($userId);
    }

    public function listForUser(int $userId, NotificationFilterData $filters): Collection
    {
        return $this->repository->listForUsers($this->visibleUserIdsFor($userId), $filters);
    }

    public function unreadCount(int $userId): int
    {
        return NotificationUnreadCountCache::remember(
            $userId,
            fn (): int => $this->repository->unreadCountForUsers($this->visibleUserIdsFor($userId)),
        );
    }

    public function bulkDelete(array $ids, int $userId): void
    {
        if ($ids === []) {
            return;
        }

        $userIds = $this->visibleUserIdsFor($userId);

        foreach ($ids as $id) {
            if ($this->repository->findForUsers((int) $id, $userIds) === null) {
                throw new AuthorizationException('You are not allowed to delete one or more selected notifications.');
            }
        }

        $this->repository->bulkDeleteForUsers($ids, $userIds);
        $this->inboxRealtime->publishCountForUser($userId);
    }

    public function countsByTab(int $userId, NotificationFilterData $filters): array
    {
        return $this->repository->countsByTabForUsers($this->visibleUserIdsFor($userId), $filters);
    }

    public function countFiltered(int $userId, NotificationFilterData $filters): int
    {
        return $this->repository->countFilteredForUsers($this->visibleUserIdsFor($userId), $filters);
    }

    public function markAllAsReadFiltered(int $userId, NotificationFilterData $filters): int
    {
        $updated = $this->repository->markAllAsReadFilteredForUsers($this->visibleUserIdsFor($userId), $filters);
        $this->inboxRealtime->publishCountForUser($userId);

        return $updated;
    }

    public function deleteAllFiltered(int $userId, NotificationFilterData $filters): int
    {
        $deleted = $this->repository->deleteAllFilteredForUsers($this->visibleUserIdsFor($userId), $filters);
        $this->inboxRealtime->publishCountForUser($userId);

        return $deleted;
    }
}
