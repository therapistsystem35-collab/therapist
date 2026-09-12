<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Services;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\DTO\NotificationFilterData;
use App\Domains\Notifications\Enums\BroadcastAudience;
use App\Domains\Notifications\Interface\Repositories\INotificationRepository;
use App\Domains\Notifications\Interface\Services\INotificationService;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Routing\NotificationRouter;
use App\Domains\PatientPortal\Interface\Services\INotificationVisibleUserResolver;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Domains\Users\Presenters\UserNamePresenter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use InvalidArgumentException;

final class NotificationService implements INotificationService
{
    public function __construct(
        private readonly INotificationRepository $repository,
        private readonly NotificationRouter $router,
        private readonly INotificationVisibleUserResolver $visibleUserResolver,
        private readonly ISubscriptionRepository $subscriptionRepository,
    ) {}

    public function notify(NotifiableEvent $event): void
    {
        foreach ($this->router->resolve($event) as $notificationData) {
            $this->repository->create($notificationData);
        }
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
                $name = trim(UserNamePresenter::format($user));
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

        $name = trim(UserNamePresenter::format($user));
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

    public function getForUser(int $userId, int $limit = 20): Collection
    {
        return $this->repository->getForUsers($this->visibleUserIdsFor($userId), $limit);
    }

    public function visibleUserIdsFor(int $userId): array
    {
        return $this->visibleUserResolver->resolveForUser($userId);
    }

    public function countUnread(int $userId): int
    {
        return $this->repository->countUnreadForUsers($this->visibleUserIdsFor($userId));
    }

    public function markAsRead(int $notificationId, int $userId): void
    {
        $userIds = $this->visibleUserIdsFor($userId);

        if ($this->repository->findForUsers($notificationId, $userIds) === null) {
            throw new AuthorizationException('You are not allowed to mark this notification as read.');
        }

        $this->repository->markAsReadForUsers($notificationId, $userIds);
    }

    public function findForUser(int $notificationId, int $userId): ?Notification
    {
        return $this->repository->findForUsers($notificationId, $this->visibleUserIdsFor($userId));
    }

    public function markAllAsRead(int $userId): void
    {
        $this->repository->markAllAsReadForUsers($this->visibleUserIdsFor($userId));
    }

    public function getFiltered(
        int $userId,
        int $limit = 20,
        ?string $fromDate = null,
        ?string $toDate = null,
    ): Collection {
        return $this->repository->getForUsersFiltered(
            $this->visibleUserIdsFor($userId),
            $limit,
            $fromDate,
            $toDate,
        );
    }

    public function deleteSelected(array $ids, int $userId): void
    {
        $this->bulkDelete($ids, $userId);
    }

    public function listForUser(int $userId, NotificationFilterData $filters): Collection
    {
        return $this->repository->listForUsers($this->visibleUserIdsFor($userId), $filters);
    }

    public function unreadCount(int $userId): int
    {
        return $this->repository->unreadCountForUsers($this->visibleUserIdsFor($userId));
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
        return $this->repository->markAllAsReadFilteredForUsers($this->visibleUserIdsFor($userId), $filters);
    }

    public function deleteAllFiltered(int $userId, NotificationFilterData $filters): int
    {
        return $this->repository->deleteAllFilteredForUsers($this->visibleUserIdsFor($userId), $filters);
    }
}
