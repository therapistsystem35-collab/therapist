<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Support;

use App\Domains\Notifications\Enums\Clinical\ClinicalNotificationType;
use App\Domains\Notifications\Enums\Discipline\PhysioNotificationType;
use App\Domains\Notifications\Events\NotificationInboxUpdated;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Presenters\NotificationPresenter;
use App\Domains\Notifications\Repositories\NotificationRepository;
use App\Domains\Patients\Models\GuardianPatient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Publishes private-channel inbox updates after notification writes.
 */
final class NotificationInboxRealtime
{
    /** Yield Reverb pressure every N sync broadcasts inside a bulk fan-out. */
    private const int BULK_YIELD_EVERY = 25;

    private const int BULK_YIELD_MICROS = 20_000;

    public function __construct(
        private readonly NotificationRepository $repository,
        private readonly NotificationVisibleUserResolver $visibleUserResolver,
    ) {}

    /**
     * Persist signal for one or more listening users.
     *
     * @param  list<int>  $listenerUserIds
     * @param  array{id: int, title: string, type: string, body: string, created_at: string|null}|null  $card
     */
    public function publish(array $listenerUserIds, ?array $card = null): void
    {
        $reason = $card === null ? 'count' : 'created';

        foreach (
            collect($listenerUserIds)
                ->map(static fn (mixed $id): int => (int) $id)
                ->filter(static fn (int $id): bool => $id > 0)
                ->unique()
                ->values() as $listenerUserId
        ) {
            $this->dispatchForUser($listenerUserId, $reason, $card);
        }
    }

    public function publishCreated(Notification $notification): void
    {
        $this->publish(
            $this->listenersForRecipient((int) $notification->to_user_id),
            $this->slimCard($notification),
        );
    }

    public function publishCountForUser(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        $this->publish([$userId], null);
    }

    /**
     * @param  list<int>  $userIds
     */
    public function publishCountForUsers(array $userIds): void
    {
        $this->publish($userIds, null);
    }

    /**
     * Created card after bulk persist (recipient + guardians), batched counts + yield.
     *
     * @param  list<int>  $recipientUserIds
     */
    public function publishCreatedForRecipients(
        array $recipientUserIds,
        string $title,
        string $body,
        string $type = 'admin_broadcast',
    ): void {
        $recipients = collect($recipientUserIds)
            ->map(static fn (mixed $id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($recipients === []) {
            return;
        }

        $card = $this->wireSafeCard(
            id: 0,
            title: $title,
            type: $type,
            body: $body,
            createdAt: now()->toIso8601String(),
        );

        $guardiansByRecipient = $this->guardiansByRecipientUserIds($recipients);

        /** @var list<int> $listenerIds */
        $listenerIds = collect($recipients)
            ->flatMap(static function (int $recipientId) use ($guardiansByRecipient): array {
                return [$recipientId, ...($guardiansByRecipient[$recipientId] ?? [])];
            })
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        NotificationUnreadCountCache::forgetMany($listenerIds);

        $visibleByListener = $this->visibleUserIdsForListeners($listenerIds);
        $allVisibleIds = collect($visibleByListener)
            ->flatten()
            ->map(static fn (mixed $id): int => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $countsByUser = $this->repository->unreadCountsByToUserId($allVisibleIds);

        $fired = 0;
        foreach ($listenerIds as $listenerUserId) {
            $visible = $visibleByListener[$listenerUserId] ?? [$listenerUserId];
            $unreadCount = 0;
            foreach ($visible as $visibleUserId) {
                $unreadCount += $countsByUser[(int) $visibleUserId] ?? 0;
            }

            NotificationUnreadCountCache::remember(
                $listenerUserId,
                fn (): int => $unreadCount,
            );

            $this->fireEvent($listenerUserId, $unreadCount, $card, 'created');

            $fired++;
            if ($fired % self::BULK_YIELD_EVERY === 0) {
                usleep(self::BULK_YIELD_MICROS);
            }
        }
    }

    /**
     * Created card for one recipient after persist (recipient + guardians).
     */
    public function publishCreatedForRecipient(
        int $recipientUserId,
        string $title,
        string $body,
        string $type = 'admin_broadcast',
        ?int $notificationId = null,
    ): void {
        if ($recipientUserId <= 0) {
            return;
        }

        $this->publish(
            $this->listenersForRecipient($recipientUserId),
            $this->wireSafeCard(
                id: $notificationId ?? 0,
                title: $title,
                type: $type,
                body: $body,
                createdAt: now()->toIso8601String(),
            ),
        );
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

        $this->fireEvent($listenerUserId, $unreadCount, $notification, $reason);
    }

    /**
     * @param  array{id: int, title: string, type: string, body: string, created_at: string|null}|null  $notification
     */
    private function fireEvent(
        int $listenerUserId,
        int $unreadCount,
        ?array $notification,
        string $reason,
    ): void {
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
     * @param  list<int>  $recipientUserIds
     * @return array<int, list<int>>
     */
    private function guardiansByRecipientUserIds(array $recipientUserIds): array
    {
        if ($recipientUserIds === []) {
            return [];
        }

        $rows = GuardianPatient::query()
            ->active()
            ->whereHas('patient', static function ($query) use ($recipientUserIds): void {
                $query->whereIn('user_id', $recipientUserIds);
            })
            ->with('patient:id,user_id')
            ->get(['guardian_user_id', 'patient_id']);

        $map = [];
        foreach ($rows as $row) {
            $wardUserId = (int) ($row->patient?->user_id ?? 0);
            $guardianId = (int) $row->guardian_user_id;
            if ($wardUserId <= 0 || $guardianId <= 0) {
                continue;
            }
            $map[$wardUserId] ??= [];
            $map[$wardUserId][] = $guardianId;
        }

        return $map;
    }

    /**
     * @param  list<int>  $listenerUserIds
     * @return array<int, list<int>>
     */
    private function visibleUserIdsForListeners(array $listenerUserIds): array
    {
        if ($listenerUserIds === []) {
            return [];
        }

        $wardsByGuardian = GuardianPatient::query()
            ->active()
            ->whereIn('guardian_user_id', $listenerUserIds)
            ->with('patient:id,user_id')
            ->get()
            ->groupBy(static fn (GuardianPatient $row): int => (int) $row->guardian_user_id);

        $result = [];
        foreach ($listenerUserIds as $listenerUserId) {
            $wardUserIds = ($wardsByGuardian[$listenerUserId] ?? collect())
                ->pluck('patient.user_id')
                ->filter()
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            /** @var list<int> */
            $result[$listenerUserId] = collect([$listenerUserId, ...$wardUserIds])
                ->filter(static fn (int $id): bool => $id > 0)
                ->unique()
                ->values()
                ->all();
        }

        return $result;
    }

    /**
     * @return list<int>
     */
    private function listenersForRecipient(int $recipientUserId): array
    {
        $guardiansByRecipient = $this->guardiansByRecipientUserIds([$recipientUserId]);

        /** @var list<int> */
        return collect([$recipientUserId, ...($guardiansByRecipient[$recipientUserId] ?? [])])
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
        return $this->wireSafeCard(
            id: (int) $notification->getKey(),
            title: (string) $notification->title,
            type: (string) $notification->type,
            body: NotificationPresenter::body($notification),
            createdAt: $notification->created_at?->toIso8601String(),
        );
    }

    /**
     * Clinical / physio copy stays out of the WS payload; inbox page hydrates via authorize.
     *
     * @return array{id: int, title: string, type: string, body: string, created_at: string|null}
     */
    private function wireSafeCard(
        int $id,
        string $title,
        string $type,
        string $body,
        ?string $createdAt,
    ): array {
        if ($this->isSensitiveInboxType($type)) {
            return [
                'id' => $id,
                'title' => 'New notification',
                'type' => $type,
                'body' => '',
                'created_at' => $createdAt,
            ];
        }

        return [
            'id' => $id,
            'title' => $title,
            'type' => $type,
            'body' => Str::limit($body, 160),
            'created_at' => $createdAt,
        ];
    }

    private function isSensitiveInboxType(string $type): bool
    {
        return ClinicalNotificationType::tryFrom($type) !== null
            || PhysioNotificationType::tryFrom($type) !== null;
    }
}
