<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Support;

use App\Domains\Notifications\Events\NotificationInboxUpdated;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Presenters\NotificationPresenter;
use App\Domains\Notifications\Repositories\NotificationRepository;
use App\Domains\PatientPortal\Services\NotificationVisibleUserResolver;
use App\Domains\Patients\Models\GuardianPatient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Publishes private-channel inbox updates after notification writes.
 */
final class NotificationInboxRealtime
{
    public function __construct(
        private readonly NotificationRepository $repository,
        private readonly NotificationVisibleUserResolver $visibleUserResolver,
    ) {}

    public function publishCreated(Notification $notification): void
    {
        $recipientUserId = (int) $notification->to_user_id;
        $slim = $this->slimCard($notification);

        foreach ($this->listenerIdsForRecipient($recipientUserId) as $listenerUserId) {
            $this->dispatchForUser($listenerUserId, 'created', $slim);
        }
    }

    public function publishCountForUser(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        $this->dispatchForUser($userId, 'count', null);
    }

    /**
     * @param  list<int>  $userIds
     */
    public function publishCountForUsers(array $userIds): void
    {
        foreach (collect($userIds)->map(static fn (mixed $id): int => (int) $id)->filter()->unique() as $userId) {
            $this->publishCountForUser($userId);
        }
    }

    /**
     * Count + toastable slim card without an Eloquent row (e.g. admin bulk insert).
     */
    public function publishCreatedNotice(
        int $listenerUserId,
        string $title,
        string $body,
        string $type = 'admin_broadcast',
        ?int $notificationId = null,
    ): void {
        if ($listenerUserId <= 0) {
            return;
        }

        $this->dispatchForUser($listenerUserId, 'created', [
            'id' => $notificationId ?? 0,
            'title' => $title,
            'type' => $type,
            'body' => Str::limit($body, 160),
            'created_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * @param  array{id: int, title: string, type: string, body: string, created_at: string|null}|null  $notification
     */
    private function dispatchForUser(int $listenerUserId, string $reason, ?array $notification): void
    {
        NotificationUnreadCountCache::forget($listenerUserId);

        $unreadCount = NotificationUnreadCountCache::remember(
            $listenerUserId,
            fn (): int => $this->repository->unreadCountForUsers(
                $this->visibleUserResolver->resolveForUser($listenerUserId),
            ),
        );

        $fire = static function () use ($listenerUserId, $unreadCount, $notification, $reason): void {
            event(new NotificationInboxUpdated(
                listenerUserId: $listenerUserId,
                unreadCount: $unreadCount,
                notification: $notification,
                reason: $reason,
            ));
        };

        // RefreshDatabase may wrap tests in a transaction; afterCommit would never run.
        if (app()->runningUnitTests() || DB::transactionLevel() === 0) {
            $fire();
        } else {
            DB::afterCommit($fire);
        }
    }

    /**
     * @return list<int>
     */
    private function listenerIdsForRecipient(int $recipientUserId): array
    {
        $guardianIds = GuardianPatient::query()
            ->active()
            ->whereHas('patient', static function ($query) use ($recipientUserId): void {
                $query->where('user_id', $recipientUserId);
            })
            ->pluck('guardian_user_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        /** @var list<int> */
        return collect([$recipientUserId, ...$guardianIds])
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array{id: int, title: string, type: string, body: string, created_at: string|null}
     */
    private function slimCard(Notification $notification): array
    {
        $body = NotificationPresenter::body($notification);

        return [
            'id' => (int) $notification->getKey(),
            'title' => (string) $notification->title,
            'type' => (string) $notification->type,
            'body' => Str::limit($body, 160),
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }
}
